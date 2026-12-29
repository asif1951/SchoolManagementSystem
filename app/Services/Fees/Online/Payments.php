<?php

namespace App\Services\Fees\Online;

use App\Jobs\SettleOnlinePayments;
use App\Models\AuditLog;
use App\Models\Fees\OnlinePayment;
use App\Models\Student;
use App\Models\User;
use App\Services\Fees\Accounts;
use App\Services\Fees\Collection as Counter;
use App\Services\Fees\Money;
use App\Services\Fees\Rules;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Fees paid on the website, made for a whole school paying at the same moment. A visitor's request only writes one row
 * and leaves; a returning visitor and the gateway's notice only mark that row. Asking the gateway and making receipts,
 * the slow part (receipt numbers are given one at a time), is done from the queue, a batch after another.
 *
 *   begin() → the gateway → returned() → settle() → receipt
 *
 * A payment nobody came back from is asked about too, so a closed browser or a lost notice loses no money.
 */
class Payments
{
    /** the least and the most the gateway takes at once, in paisa */
    private const LEAST = 1000;

    private const MOST = 50000000;

    /** seconds until the gateway is asked again: about money it reported, and about payments left half way */
    private const AGAIN = ['checking' => [15, 60, 120, 300, 900, 3600, 21600, 86400], 'started' => [3600, 21600, 86400]];

    public function __construct(private SslCommerz $gateway, private Counter $counter, private Accounts $accounts, private Rules $rules)
    {
    }

    /** the newest enrolment of a student who knows both the ID and the date of birth */
    public static function student(string $code, string $born): ?Student
    {
        return Student::query()->with('schoolClass')->where('student_id', trim($code))->whereDate('date_of_birth', $born)->orderByDesc('academic_year')->first();
    }

    /** what the page shows of a student's fees */
    public function position(Student $s): array
    {
        $profile = Accounts::profile($s);
        $on = now('Asia/Dhaka')->toDateString();
        $partial = $this->rules->for($s->schoolClass?->class_name)['partial'];

        return [
            'student' => ['name' => $s->student_name, 'code' => $s->student_id, 'roll' => $s->roll_number, 'class' => trim(($s->schoolClass?->class_name ?? '') . ' ' . ($s->schoolClass?->section ?? ''))],
            'dues' => $this->accounts->open($profile, $on)->map(fn ($d) => ['id' => $d->id, 'head' => $d->head, 'head_bn' => $d->head_bn, 'period' => $d->period_label, 'due_date' => $d->due_date,
                'overdue' => $d->due_date < $on, 'open' => $d->open / 100, 'late' => $d->late / 100, 'total' => ($d->open + $d->late) / 100])->values()->all(),
            // with "chosen by hand" the cashier splits a part payment; a visitor pays the chosen fees in full
            'partial' => (bool) $partial['allow'] && $partial['order'] !== 'manual',
            'least' => self::LEAST / 100,
            'recent' => OnlinePayment::where('profile_id', $profile)->whereIn('status', ['checking', 'paid', 'attention', 'refunded'])->orderByDesc('id')->limit(5)->get()
                ->map(fn ($p) => ['id' => $p->id, 'date' => $p->created_at->timezone('Asia/Dhaka')->toDateString(), 'amount' => (float) $p->amount, 'status' => $p->status, 'url' => route('pay-fees.status', $p->token)])->all(),
        ];
    }

    /** @return string the gateway's page to send the visitor to */
    public function begin(Student $s, array $dues, mixed $amount, bool $sandbox): string
    {
        $dues = array_values(array_unique(array_map('intval', $dues)));
        sort($dues);
        $profile = Accounts::profile($s);

        ! OnlinePayment::where('profile_id', $profile)->where('status', 'checking')->where('created_at', '>', now()->subHours(2))->exists()
            || Money::fail('pay', 'Your earlier payment is still being confirmed. Please wait a little.');

        $q = $this->counter->quote($s, ['dues' => $dues, 'amount' => $amount], Setup::collector());
        $q['errors'] === [] || Money::fail('pay', $q['errors'][0]);
        $paisa = $q['totals']['to_collect'];
        $paisa >= self::LEAST || Money::fail('pay', 'The least that can be paid online is ৳ 10.');
        $paisa <= self::MOST || Money::fail('pay', 'The most that can be paid online at once is ৳ 5,00,000.');

        // the same payment asked for again goes back to the same page of the gateway, where it can be paid only once
        $open = OnlinePayment::where('profile_id', $profile)->where('status', 'started')->where('sandbox', $sandbox)->whereNotNull('gateway_url')
            ->where('created_at', '>', now()->subMinutes(10))->latest('id')->first();
        if ($open && $open->dues === $dues && Money::paisa($open->amount) === $paisa) {
            return $open->gateway_url;
        }

        $p = OnlinePayment::create(['token' => Str::random(40), 'tran_id' => 'FEE' . Str::upper(Str::random(20)), 'student_id' => $s->id, 'profile_id' => $profile, 'dues' => $dues,
            'amount' => Money::taka($paisa), 'late_on' => now('Asia/Dhaka')->toDateString(), 'sandbox' => $sandbox, 'status' => 'started', 'next_check_at' => now()->addMinutes(15)]);

        $phone = preg_replace('/\D/', '', (string) ($s->guardian_phone ?: $s->father_phone));
        $r = $this->gateway->start($p, ['name' => $s->student_name, 'phone' => $phone ?: '01700000000', 'email' => 'fees@' . (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'school.invalid')]);

        if ($r['url'] === null) {
            $p->update(['status' => 'failed', 'problem' => Str::limit($r['error'], 250), 'next_check_at' => null]);
            Money::fail('pay', 'The payment page could not be opened. Please try again in a moment.');
        }

        $p->update(['gateway_url' => $r['url']]);

        return $r['url'];
    }

    /** the visitor or the gateway says it was paid: ask the gateway soon */
    public function returned(OnlinePayment $p): void
    {
        $n = OnlinePayment::whereKey($p->id)->whereIn('status', ['started', 'failed', 'cancelled', 'expired'])->update(['status' => 'checking', 'checks' => 0, 'next_check_at' => now()]);
        $n && SettleOnlinePayments::dispatch();
    }

    /** said to have failed or been given up: the gateway is still asked once, a little later */
    public function gaveUp(OnlinePayment $p, string $status): void
    {
        OnlinePayment::whereKey($p->id)->where('status', 'started')->update(['status' => $status, 'next_check_at' => now()->addMinutes(10)]);
    }

    /** @return Collection<int,OnlinePayment> those to ask the gateway about now; money already reported comes first */
    public function waiting(int $limit): Collection
    {
        return OnlinePayment::where('next_check_at', '<=', now())->orderByRaw("status = 'checking' DESC")->orderBy('next_check_at')->limit($limit)->get();
    }

    /** ask the gateway about these and record what it says */
    public function settle(Collection $payments): void
    {
        $answers = $payments->isEmpty() ? [] : $this->gateway->check($payments);

        foreach ($payments as $p) {
            try {
                $this->record($p->id, $answers[$p->id] ?? ['state' => 'silent']);
            } catch (\Throwable $e) {
                // one payment that cannot be recorded holds up nobody else; it is tried again
                report($e);
                OnlinePayment::whereKey($p->id)->update(['next_check_at' => now()->addMinutes(5)]);
            }
        }
    }

    private function record(int $id, array $answer): void
    {
        DB::transaction(function () use ($id, $answer) {
            // the queue and the visitor's own page may both be here: the second finds it done
            $p = OnlinePayment::lockForUpdate()->findOrFail($id);

            if (in_array($p->status, OnlinePayment::FINAL, true)) {
                $p->next_check_at === null || $p->update(['next_check_at' => null]);

                return;
            }

            if ($answer['state'] !== 'paid') {
                $this->notPaid($p, $answer['state']);

                return;
            }

            $d = $answer['data'];
            $p->fill(['received' => Money::taka($d['amount']), 'charge' => $d['store_amount'] === null ? null : Money::taka(max(0, $d['amount'] - $d['store_amount'])),
                'bank_tran_id' => mb_substr($d['bank_tran_id'], 0, 80) ?: null, 'card_type' => mb_substr($d['card_type'], 0, 60) ?: null, 'confirmed_at' => now(), 'next_check_at' => null, 'problem' => null]);

            if ($d['currency'] !== 'BDT' || $d['amount'] !== Money::paisa($p->amount)) {
                $p->fill(['status' => 'attention', 'problem' => "The gateway received {$p->received} {$d['currency']}, not the {$p->amount} asked for."])->save();
            } elseif ($p->sandbox) {
                $p->fill(['status' => 'paid'])->save();
            } elseif ($d['risky']) {
                $p->fill(['status' => 'attention', 'problem' => 'The gateway marks this payment as risky. Make sure of it in the SSLCommerz panel first.'])->save();
            } else {
                $this->receipt($p, ['dues' => $p->dues, 'amount' => $p->amount]);
            }
        }, 3);
    }

    private function notPaid(OnlinePayment $p, string $state): void
    {
        if ($state === 'silent') {
            $p->update(['next_check_at' => now()->addMinutes(2)]);

            return;
        }

        $steps = self::AGAIN[$p->status] ?? [];

        if ($state === 'failed' || ! isset($steps[$p->checks])) {
            $end = ['started' => $state === 'failed' ? 'failed' : 'expired', 'checking' => 'failed'][$p->status] ?? $p->status;
            $p->update(['status' => $end, 'next_check_at' => null, 'problem' => $p->status === 'checking' ? 'The gateway has no money for this payment.' : $p->problem]);

            return;
        }

        $p->update(['next_check_at' => now()->addSeconds($steps[$p->checks]), 'checks' => $p->checks + 1]);
    }

    /** the money is here: make the receipt, or leave it for the office with the reason */
    private function receipt(OnlinePayment $p, array $choice): bool
    {
        if (! $p->student) {
            $p->fill(['status' => 'attention', 'problem' => 'The record of this student was deleted.'])->save();

            return false;
        }

        try {
            $receipt = $this->counter->collect($p->student, $choice, [['method' => Setup::methodId(), 'amount' => $p->received, 'reference' => $p->bank_tran_id ?: $p->tran_id]],
                "online-{$p->id}", Setup::collector(), confirmed: true, note: "Paid online, {$p->tran_id}", lateOn: $p->late_on);
        } catch (ValidationException $e) {
            $p->fill(['status' => 'attention', 'problem' => Str::limit($e->getMessage(), 250)])->save();

            return false;
        }

        $p->fill(['status' => 'paid', 'fee_receipt_id' => $receipt->id, 'problem' => null])->save();

        return true;
    }

    // ---- the office, on a payment that needs attention -------------------------------------------------------------------

    /**
     * retry  the receipt as it was meant (after the cause is put right, or a risky payment is found good)
     * place  the money on whatever is due now, oldest first, and the rest as an advance
     * refund it was given back in the gateway's panel; nothing was entered in the books, so nothing is taken out
     */
    public function resolve(OnlinePayment $p, string $how, ?string $note, User $by): void
    {
        DB::transaction(function () use ($p, $how, $note, $by) {
            $p = OnlinePayment::lockForUpdate()->findOrFail($p->id);
            $p->status === 'attention' && ! $p->sandbox || Money::fail('online', 'This payment no longer needs attention.');

            if ($how === 'refund') {
                $p->fill(['status' => 'refunded', 'note' => $note]);
            } elseif (! $this->receipt($p, $how === 'place' ? $this->spread($p) : ['dues' => $p->dues, 'amount' => $p->received])) {
                Money::fail('online', $p->problem);
            }

            $p->fill(['handled_by' => $by->id])->save();
            AuditLog::record($p, "fee.online_{$how}", array_filter(['amount' => $p->received, 'note' => $note, 'receipt' => $p->fee_receipt_id]), $by->id);
        });
    }

    private function spread(OnlinePayment $p): array
    {
        $left = Money::paisa($p->received);
        $amounts = [];

        foreach ($this->accounts->open($p->profile_id, (string) $p->late_on) as $d) {
            if ($left > 0) {
                $amounts[$d->id] = min($left, $d->open + $d->late);
                $left -= $amounts[$d->id];
            }
        }

        return ['dues' => array_keys($amounts), 'amount' => Money::taka(array_sum($amounts)), 'amounts' => array_map(fn ($a) => Money::taka($a), $amounts), 'advance' => Money::taka($left)];
    }
}
