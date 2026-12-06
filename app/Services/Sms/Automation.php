<?php

namespace App\Services\Sms;

use App\Models\Sms\Rule;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The automatic messages. Each rule looks at the real records (admissions, attendance, receipts, fees, published results)
 * since it was switched on, and makes one message per event: a repeat run never sends the same message twice.
 * Nothing before the moment a rule was switched on is sent.
 */
final class Automation
{
    public const BULK_FALLBACK = 20;

    public function __construct(private Outbox $outbox)
    {
    }

    /** @return array<string,int> rule key => messages made */
    public function run(): array
    {
        $gateway = Outbox::defaultGateway();
        $done = [];

        foreach (Rule::with('template')->where('is_active', true)->get() as $rule) {
            if (! $gateway || ! $rule->template || ! $rule->template->is_active) {
                continue;     // nothing is lost: the rule's mark stays where it was
            }
            $done[$rule->key] = match ($rule->key) {
                'admission'    => $this->admission($rule, $gateway->id),
                'absence'      => $this->absence($rule, $gateway->id),
                'payment'      => $this->payment($rule, $gateway->id),
                'due_reminder' => $this->due($rule, $gateway->id),
                'result'       => $this->result($rule, $gateway->id),
                default        => 0,
            };
            $rule->update(['last_run_at' => now()]);
        }

        return $done;
    }

    /** the mark of a rule when it is switched on: what happened before is never sent */
    public static function mark(string $key): int
    {
        return match ($key) {
            'admission' => (int) Student::max('id'),
            'payment'   => (int) DB::table('fee_receipts')->max('id'),
            'result'    => now()->timestamp,
            default     => 0,
        };
    }

    private function admission(Rule $r, int $gw): int
    {
        $new = Student::query()->where('id', '>', $r->cursor)->where('status', 'active')->orderBy('id')->limit(2000)->get();
        if ($new->isEmpty()) {
            return 0;
        }
        $r->update(['cursor' => $new->last()->id]);

        // many students at once is an import, not an admission desk
        if ($new->count() > (int) ($r->settings['skip_bulk_over'] ?? self::BULK_FALLBACK)) {
            return 0;
        }

        return $this->send($r, $gw, $new->map(fn (Student $s) => $this->row($s, 'admission:' . $s->id))->filter()->values());
    }

    private function absence(Rule $r, int $gw): int
    {
        $now = now('Asia/Dhaka');
        if ($now->format('H:i') < ($r->settings['send_after'] ?? '10:30')) {
            return 0;
        }
        $today = $now->toDateString();
        $ids = DB::table('attendance_records')->where('date', $today)->where('status', 'absent')->where('slot_key', 0)
            ->where('created_at', '>=', $r->enabled_at ?? now())->pluck('student_id');

        return $this->send($r, $gw, Student::whereIn('id', $ids)->where('status', 'active')->get()->map(fn (Student $s) => $this->row($s, "absent:{$s->id}:{$today}"))->filter()->values(), new Context(null, $today));
    }

    private function payment(Rule $r, int $gw): int
    {
        $rec = DB::table('fee_receipts')->where('id', '>', $r->cursor)->where('status', 'posted')->orderBy('id')->limit(2000)->get();
        if ($rec->isEmpty()) {
            return 0;
        }
        $r->update(['cursor' => $rec->last()->id]);
        $students = Student::whereIn('id', $rec->pluck('student_id'))->get()->keyBy('id');
        $made = 0;

        foreach ($rec as $x) {
            if ($s = $students[$x->student_id] ?? null) {
                $row = $this->row($s, 'receipt:' . $x->id);
                $made += $row ? $this->send($r, $gw, collect([$row]), null, ['amount_paid' => rtrim(rtrim(number_format((float) $x->total, 2, '.', ''), '0'), '.'), 'receipt_no' => $x->receipt_no, 'date' => Carbon::parse($x->date)->format('d-m-Y')]) : 0;
            }
        }

        return $made;
    }

    private function due(Rule $r, int $gw): int
    {
        $now = now('Asia/Dhaka');
        if ($now->day < (int) ($r->settings['day_of_month'] ?? 5) || $now->format('H:i') < ($r->settings['send_after'] ?? '10:00')) {
            return 0;
        }
        $month = $now->format('Y-m');
        if (($r->settings['last_month'] ?? null) === $month) {
            return 0;
        }

        $min = (float) ($r->settings['min_due'] ?? 1);
        $profiles = DB::table('fee_dues')->whereNull('cancelled_at')->where('balance', '>', 0)->groupBy('profile_id')->havingRaw('sum(balance) >= ?', [$min])->pluck('profile_id');
        $made = 0;

        Student::whereIn('profile_id', $profiles)->where('status', 'active')->orderBy('id')->chunkById(500, function ($chunk) use ($r, $gw, $month, &$made) {
            $made += $this->send($r, $gw, $chunk->map(fn (Student $s) => $this->row($s, "due:{$s->profile_id}:{$month}"))->filter()->values());
        });
        $r->update(['settings' => ($r->settings ?? []) + ['last_month' => $month]]);

        return $made;
    }

    private function result(Rule $r, int $gw): int
    {
        $since = Carbon::createFromTimestamp($r->cursor);
        $links = DB::table('exam_classes')->whereNotNull('published_at')->where('published_at', '>', $since)->get();
        if ($links->isEmpty()) {
            return 0;
        }
        $r->update(['cursor' => Carbon::parse($links->max('published_at'))->timestamp]);
        $made = 0;

        foreach ($links as $l) {
            $ids = DB::table('exam_results')->where(['exam_id' => $l->exam_id, 'class_id' => $l->class_id])->pluck('student_id');
            $rows = Student::whereIn('id', $ids)->where('status', 'active')->get()->map(fn (Student $s) => $this->row($s, "result:{$l->exam_id}:{$s->id}"))->filter()->values();
            $made += $this->send($r, $gw, $rows, new Context($l->exam_id));
        }

        return $made;
    }

    /** a student's guardian as a recipient, or null when there is no usable number */
    private function row(Student $s, string $key): ?array
    {
        $phone = Text::phone(Recipients::phonesOf($s, 'guardian')[0] ?? null);

        return $phone ? ['type' => 'student', 'id' => $s->id, 'name' => $s->student_name, 'phone' => $phone, 'student' => $s, 'dedupe' => $key] : null;
    }

    private function send(Rule $r, int $gw, $rows, ?Context $ctx = null, array $extra = []): int
    {
        if ($rows->isEmpty()) {
            return 0;
        }

        return $this->outbox->make($rows, ['body' => $r->template->body, 'category_id' => $r->category_id, 'template_id' => $r->template_id, 'gateway_id' => $gw, 'source' => 'auto', 'ctx' => $ctx ?? new Context(), 'extra' => $extra])['created'];
    }
}
