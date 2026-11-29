<?php

namespace App\Services\Accounts;

use App\Models\Accounts\Account;
use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\JournalEntry;
use App\Models\Accounts\JournalLine;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * THE ONLY WAY ANYTHING IS WRITTEN TO THE LEDGER. Fees, payroll, vouchers and assets describe what happened (a date, a
 * narration and the lines); this checks it, numbers it, writes it and records it in the audit trail.
 *
 *   record()   write and post at once (money already received or paid)
 *   draft() → submit() → approve() → post()   for documents that need approval
 *   reverse()  the only correction of a posted entry: a new entry with the opposite lines
 *
 * An entry is accepted only when debits equal credits to the paisa, its date falls in an open fiscal year, and no line
 * touches an account inside a locked period. Errors are validation messages under the key `ledger`.
 *
 * Entry data: ['type', 'date' => 'Y-m-d', 'narration', 'source' => ?Model, 'key' => ?string,
 *              'lines' => [['account' => id|system key, 'debit' => …|'credit' => …, 'student_id', 'employee_id', 'narration'], …]]
 */
class Posting
{
    private static int $writing = 0;

    private const MAX_PAISA = 999999999999999;

    public function __construct(private VoucherNumbers $numbers)
    {
    }

    /** true only while this service is writing: the journal models refuse every other save */
    public static function writing(): bool
    {
        return self::$writing > 0;
    }

    /** @param array<string,mixed> $data */
    public function record(array $data, User $by): JournalEntry
    {
        unset($data['reverses']);                       // only reverse() links an entry to the one it cancels

        return $this->transaction(function () use ($data, $by) {
            $entry = $this->create($data, $by, 'approved');

            return $this->finalize($entry, $by);
        });
    }

    /** @param array<string,mixed> $data */
    public function draft(array $data, User $by): JournalEntry
    {
        unset($data['reverses']);                       // only reverse() links an entry to the one it cancels

        return $this->transaction(function () use ($data, $by) {
            $entry = $this->create($data, $by, 'draft');
            $this->log($entry, 'acc.drafted', $by);

            return $entry;
        });
    }

    public function submit(JournalEntry $entry, User $by): JournalEntry
    {
        return $this->move($entry, 'draft', 'pending', 'acc.submitted', $by);
    }

    /** Who may approve is decided by the caller (the approval rules); this only keeps the order of steps. */
    public function approve(JournalEntry $entry, User $by): JournalEntry
    {
        return $this->move($entry, 'pending', 'approved', 'acc.approved', $by, ['approved_by' => $by->id]);
    }

    /** send a pending document back to draft */
    public function reject(JournalEntry $entry, User $by, string $remarks): JournalEntry
    {
        trim($remarks) !== '' || $this->fail('Say why it is rejected.');

        return $this->move($entry, 'pending', 'draft', 'acc.rejected', $by, [], ['remarks' => trim($remarks)]);
    }

    public function post(JournalEntry $entry, User $by): JournalEntry
    {
        return $this->transaction(function () use ($entry, $by) {
            $entry = $this->locked($entry);
            $entry->status === 'approved' || $this->fail('Only an approved entry can be posted.');

            return $this->finalize($entry, $by);
        });
    }

    /**
     * Cancel a posted entry with an opposite one, dated today unless said otherwise. The original keeps its lines and
     * is marked reversed; its business key is freed so the corrected entry can be recorded.
     */
    public function reverse(JournalEntry $entry, User $by, string $reason, ?string $date = null): JournalEntry
    {
        $reason = trim($reason);
        $reason !== '' || $this->fail('Give the reason for the reversal.');

        return $this->transaction(function () use ($entry, $by, $reason, $date) {
            $entry = $this->locked($entry);
            $entry->status === 'posted' || $this->fail($entry->status === 'reversed' ? 'This entry has already been reversed.' : 'Only a posted entry can be reversed.');
            $entry->voucher_type !== 'reversal' || $this->fail('A reversal cannot be reversed. Record the correct entry instead.');

            $date ??= now('Asia/Dhaka')->toDateString();
            $date >= $entry->date->toDateString() || $this->fail('A reversal cannot be dated before the entry it reverses.');

            $reversal = $this->create([
                'type' => 'reversal', 'date' => $date, 'narration' => mb_substr("Reversal of {$entry->voucher_no}: {$reason}", 0, 500),
                'source' => $entry->source_type ? [$entry->source_type, $entry->source_id] : null,
                'reverses' => $entry->id,
                // the opposite of every line; accounts switched off since are still allowed, or nothing could be corrected
                // a very long entry (year opening) stays in the journal; the trail notes its size
            'lines' => $entry->lines->count() > 200 ? ['count' => $entry->lines->count()] : $entry->lines->map(fn ($l) => ['account' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit,
                    'student_id' => $l->student_id, 'employee_id' => $l->employee_id, 'narration' => $l->narration])->all(),
            ], $by, 'approved', allowInactive: true);
            $reversal = $this->finalize($reversal, $by);

            $entry->forceFill(['status' => 'reversed', 'posting_key' => null])->save();
            $this->log($entry, 'acc.reversed', $by, ['reversal' => $reversal->voucher_no, 'reason' => $reason]);

            return $reversal;
        });
    }

    // ------------------------------------------------------------------

    private function transaction(\Closure $work): mixed
    {
        self::$writing++;

        try {
            return DB::transaction($work, 3);
        } finally {
            self::$writing--;
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['ledger' => $message]);
    }

    private function locked(JournalEntry $entry): JournalEntry
    {
        return JournalEntry::query()->lockForUpdate()->findOrFail($entry->id)->load('lines');
    }

    private function move(JournalEntry $entry, string $from, string $to, string $event, User $by, array $set = [], array $note = []): JournalEntry
    {
        return $this->transaction(function () use ($entry, $from, $to, $event, $by, $set, $note) {
            $entry = $this->locked($entry);
            $entry->status === $from || $this->fail("The entry is {$entry->status}; this step needs it to be {$from}.");
            $entry->forceFill(['status' => $to] + $set)->save();
            $this->log($entry, $event, $by, $note);

            return $entry;
        });
    }

    /** amount as whole paisa; refuses anything that is not a plain amount with at most two decimals */
    private function paisa(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        $text = is_float($value) ? rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.') : trim((string) $value);

        preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/', $text, $m) || $this->fail("\"{$text}\" is not a valid amount: use a positive number with at most two decimals.");

        $paisa = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
        $paisa <= self::MAX_PAISA || $this->fail('The amount is too large.');

        return $paisa;
    }

    private static function taka(int $paisa): string
    {
        return sprintf('%d.%02d', intdiv($paisa, 100), $paisa % 100);
    }

    /** @return array<int,array<string,mixed>> the lines as they will be stored, balanced */
    private function lines(array $lines, bool $allowInactive, int $most): array
    {
        count($lines) >= 2 || $this->fail('An entry needs at least two lines.');
        count($lines) <= $most || $this->fail('An entry may not have more than ' . number_format($most) . ' lines.');

        $keys = array_column($lines, 'account');
        $ids = array_filter($keys, fn ($k) => is_int($k) || ctype_digit((string) $k));
        $names = array_diff($keys, $ids);
        // shared lock: a period being finalized for one of these accounts waits for this posting, and the reverse
        $accounts = Account::query()->whereIn('id', $ids)->orWhereIn('system_key', $names)->sharedLock()->get();
        $byId = $accounts->keyBy('id');
        $byKey = $accounts->whereNotNull('system_key')->keyBy('system_key');

        $out = [];
        $debit = 0;
        $credit = 0;

        foreach (array_values($lines) as $i => $line) {
            $n = $i + 1;
            $key = $line['account'] ?? null;
            $account = (is_int($key) || ctype_digit((string) $key) ? $byId->get((int) $key) : $byKey->get($key)) ?? $this->fail("Line {$n}: the account does not exist.");
            ! $account->is_group || $this->fail("Line {$n}: {$account->code} {$account->name_en} is a heading; post to an account under it.");
            $account->is_active || $allowInactive || $this->fail("Line {$n}: {$account->code} {$account->name_en} is switched off.");

            $d = $this->paisa($line['debit'] ?? null);
            $c = $this->paisa($line['credit'] ?? null);
            ($d > 0) !== ($c > 0) || $this->fail("Line {$n}: give either a debit or a credit.");
            $debit += $d;
            $credit += $c;

            $out[] = ['account_id' => $account->id, 'debit' => self::taka($d), 'credit' => self::taka($c), 'student_id' => $line['student_id'] ?? null,
                'employee_id' => $line['employee_id'] ?? null, 'narration' => isset($line['narration']) ? mb_substr((string) $line['narration'], 0, 255) : null];
        }

        $debit === $credit || $this->fail('The entry does not balance: debit ' . self::taka($debit) . ', credit ' . self::taka($credit) . '.');

        foreach (['student_id' => 'students', 'employee_id' => 'employees'] as $column => $table) {
            $wanted = array_unique(array_filter(array_column($out, $column)));
            $found = 0;

            foreach (array_chunk($wanted, 5000) as $part) {
                $found += DB::table($table)->whereIn('id', $part)->count();
            }

            $found === count($wanted) || $this->fail('A line names a ' . ($column === 'student_id' ? 'student' : 'staff member') . ' who does not exist.');
        }

        return $out;
    }

    /** the open fiscal year of a date; held with a shared lock so it cannot be closed while this entry is written */
    private function yearOf(string $date): FiscalYear
    {
        $years = FiscalYear::query()->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->sharedLock()->get();
        $years->isNotEmpty() || $this->fail("There is no fiscal year for {$date}.");
        $years->count() === 1 || $this->fail("More than one fiscal year covers {$date}. Correct the fiscal years first.");
        ! $years[0]->isClosed() || $this->fail("The fiscal year {$years[0]->name} is closed.");

        return $years[0];
    }

    private function assertNotLocked(string $date, array $accountIds): void
    {
        $lock = DB::table('ledger_locks as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->whereIn('l.account_id', $accountIds)
            ->where('l.starts_on', '<=', $date)->where('l.ends_on', '>=', $date)->first(['a.name_en', 'l.starts_on', 'l.ends_on', 'l.reason']);

        ! $lock || $this->fail("{$lock->name_en} is locked from " . substr($lock->starts_on, 0, 10) . ' to ' . substr($lock->ends_on, 0, 10) . " ({$lock->reason}). Use a later date.");
    }

    private function create(array $data, User $by, string $status, bool $allowInactive = false): JournalEntry
    {
        $type = $data['type'] ?? '';
        isset(JournalEntry::TYPES[$type]) || $this->fail('Unknown voucher type.');
        $type !== 'reversal' || isset($data['reverses']) || $this->fail('A reversal is made by reversing an entry.');

        $date = (string) ($data['date'] ?? '');
        preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || $this->fail('Give a valid date.');

        $narration = trim((string) ($data['narration'] ?? ''));
        $narration !== '' || $this->fail('Give a narration.');

        $year = $this->yearOf($date);
        // an opening entry carries every student's and staff member's balance, so it may be long
        $lines = $this->lines($data['lines'] ?? [], $allowInactive || $type === 'opening', $type === 'opening' || $type === 'reversal' ? 200000 : 2000);
        $this->assertNotLocked($date, array_column($lines, 'account_id'));

        $source = $data['source'] ?? null;
        [$sourceType, $sourceId] = $source instanceof Model ? [$source->getMorphClass(), $source->getKey()] : ($source ?? [null, null]);

        try {
            $entry = JournalEntry::create(['voucher_type' => $type, 'date' => $date, 'fiscal_year_id' => $year->id, 'narration' => mb_substr($narration, 0, 500),
                'source_type' => $sourceType, 'source_id' => $sourceId, 'posting_key' => $data['key'] ?? null, 'status' => $status, 'created_by' => $by->id,
                'reversed_entry_id' => $data['reverses'] ?? null]);
        } catch (UniqueConstraintViolationException) {
            $this->fail(isset($data['reverses']) ? 'This entry has already been reversed.' : 'This has already been recorded in the ledger.');
        }

        // checked above and written inside this service: inserted in bulk
        $now = now();

        foreach (array_chunk($lines, 500) as $chunk) {
            JournalLine::insert(array_map(fn ($l) => $l + ['journal_entry_id' => $entry->id, 'created_at' => $now, 'updated_at' => $now], $chunk));
        }

        return $entry->load('lines');
    }

    /** number and post an approved entry, checking again what may have changed since it was written */
    private function finalize(JournalEntry $entry, User $by): JournalEntry
    {
        $date = $entry->date->toDateString();
        $year = $this->yearOf($date);
        $ids = $entry->lines->pluck('account_id')->unique()->values()->all();
        Account::query()->whereIn('id', $ids)->sharedLock()->get(['id']);
        $this->assertNotLocked($date, $ids);

        $sum = fn (string $side) => $entry->lines->sum(fn ($l) => $this->paisa($l->{$side} === '0.00' ? null : $l->{$side}));
        $sum('debit') === $sum('credit') || $this->fail('The entry does not balance.');

        $entry->forceFill(['status' => 'posted', 'fiscal_year_id' => $year->id, 'voucher_no' => $this->numbers->next($year, $entry->voucher_type), 'posted_at' => now()])->save();
        $this->log($entry, 'acc.posted', $by);

        return $entry;
    }

    /** the audit trail keeps what the entry said at each step */
    private function log(JournalEntry $entry, string $event, User $by, array $note = []): void
    {
        AuditLog::record($entry, $event, [
            'voucher_no' => $entry->voucher_no, 'type' => $entry->voucher_type, 'date' => $entry->date->toDateString(), 'status' => $entry->status, 'narration' => $entry->narration,
            'lines' => $entry->lines->map(fn ($l) => array_filter(['account_id' => $l->account_id, 'debit' => $l->debit, 'credit' => $l->credit, 'student_id' => $l->student_id, 'employee_id' => $l->employee_id], fn ($v) => $v !== null))->all(),
        ] + $note, $by->id);
    }
}
