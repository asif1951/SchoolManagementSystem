<?php

namespace App\Services\Hr;

use App\Models\AuditLog;
use App\Models\Hr\Committee;
use App\Models\Hr\CommitteeMember;
use App\Models\Hr\Employee;
use App\Models\Hr\Leave;
use App\Models\Hr\LeaveType;
use App\Models\User;
use App\Services\AcademicCalendar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The rules of teacher and staff leave. The office screens and, later, a teacher's own dashboard both come through here
 * (`source` says which), so the same checks apply to either. Who may call is checked by the controller.
 */
class Leaves
{
    public function __construct(private AcademicCalendar $calendar, private Balances $balances, private Files $files)
    {
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /**
     * The days a leave takes: the school's working days in the range (weekly off days, holidays and closures come from
     * the Academic Calendar).
     *
     * @return array<string,float> date => 1 or 0.5
     */
    public function days(string $from, string $to, bool $half): array
    {
        return array_fill_keys($this->calendar->workingDays($from, $to), $half ? 0.5 : 1.0);
    }

    private function perYear(array $days): array
    {
        $out = [];

        foreach ($days as $date => $n) {
            $y = (int) substr($date, 0, 4);
            $out[$y] = ($out[$y] ?? 0) + $n;
        }

        return $out;
    }

    /** why these days do not fit the person's balance, or null */
    private function short(Employee $e, LeaveType $t, array $days, bool $countPending, ?int $exceptLeave = null): ?string
    {
        foreach ($this->perYear($days) as $year => $need) {
            $this->balances->ensure($year, collect([$e]));
            $b = $this->balances->of([$e->id], $year, $exceptLeave)[$e->id][$t->id] ?? null;

            if ($b && $b['remaining'] !== null) {
                $free = $b['remaining'] - ($countPending ? $b['pending'] : 0);

                if ($need > $free + 0.001) {
                    return "Not enough {$t->name_en} balance for {$year}: {$need} day(s) asked, " . max(0, $free) . ' available' . ($countPending && $b['pending'] > 0 ? " ({$b['pending']} more waiting for approval)" : '') . '.';
                }
            }
        }

        return null;
    }

    /** what the application screen shows while it is filled in */
    public function preview(Employee $e, LeaveType $t, ?string $from, ?string $to, bool $half): array
    {
        $days = $from && $to && $to >= $from ? $this->days($from, $half ? $from : $to, $half) : [];
        $year = (int) substr($from ?: AcademicCalendar::today(), 0, 4);
        $this->balances->ensure($year, collect([$e]));

        return ['days' => array_sum($days), 'balance' => $this->balances->of([$e->id], $year)[$e->id][$t->id] ?? null, 'year' => $year,
            'problem' => ! $t->fits($e) ? 'This leave type is not for this person.' : ($days ? $this->short($e, $t, $days, true) : ($from && $to ? 'There is no working day in these dates.' : null))];
    }

    private function overlaps(int $employeeId, string $from, string $to, ?int $except = null): bool
    {
        return Leave::where('employee_id', $employeeId)->whereIn('status', ['pending', 'approved'])->where('id', '!=', (int) $except)
            ->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)->exists();
    }

    /** @param array{leave_type_id:int, starts_on:string, ends_on:string, half_day:bool, reason:string, substitute_id:?int} $d */
    public function apply(User $by, Employee $employee, array $d, ?UploadedFile $document = null, string $source = 'office'): Leave
    {
        $type = LeaveType::findOrFail($d['leave_type_id']);
        $half = (bool) $d['half_day'];
        $d['ends_on'] = $half ? $d['starts_on'] : $d['ends_on'];

        $employee->status === 'active' || $this->fail('employee_id', 'This person is no longer working here.');
        $type->is_active && $type->fits($employee) || $this->fail('leave_type_id', 'This leave type is not available to this person.');
        ! $employee->incomplete || $this->fail('employee_id', 'Complete this person\'s HR record (gender, mobile, designation and joining date) first.');
        $d['starts_on'] >= $employee->joining_date->toDateString() || $this->fail('starts_on', 'The leave starts before the joining date.');
        ! $type->needs_document || $document || $this->fail('document', "{$type->name_en} needs a supporting document.");

        $substitute = $d['substitute_id'] ?? null;

        if ($substitute) {
            $employee->kind === 'teacher' || $this->fail('substitute_id', 'Only a teacher has a substitute teacher.');
            (int) $substitute !== $employee->id && Employee::whereKey($substitute)->where('kind', 'teacher')->where('status', 'active')->exists() || $this->fail('substitute_id', 'Choose another current teacher.');
            $this->overlaps((int) $substitute, $d['starts_on'], $d['ends_on']) && $this->fail('substitute_id', 'The substitute teacher is on leave then.');
        }

        $path = $name = null;

        try {
            return DB::transaction(function () use ($by, $employee, $type, $d, $half, $document, $source, $substitute, &$path, &$name) {
                Employee::whereKey($employee->id)->lockForUpdate()->first();            // one application at a time per person
                $this->overlaps($employee->id, $d['starts_on'], $d['ends_on']) && $this->fail('starts_on', 'There is already a pending or approved leave in these dates.');

                $days = $this->days($d['starts_on'], $d['ends_on'], $half);
                $days || $this->fail('starts_on', 'There is no working day in these dates.');
                ($why = $this->short($employee, $type, $days, true)) && $this->fail('leave_type_id', $why);

                if ($document) {
                    [$path, $name] = $this->files->document($document);
                }

                $leave = Leave::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'starts_on' => $d['starts_on'], 'ends_on' => $d['ends_on'], 'half_day' => $half,
                    'days' => array_sum($days), 'reason' => trim($d['reason']), 'document' => $path, 'document_name' => $name, 'substitute_id' => $substitute,
                    'applied_by' => $by->id, 'source' => $source]);
                $this->writeDays($leave, $days);
                AuditLog::record($leave, 'hr.leave_applied', ['employee' => $employee->id, 'days' => array_sum($days)], $by->id);

                return $leave;
            });
        } catch (\Throwable $e) {
            $this->files->delete($path);

            throw $e;
        }
    }

    private function writeDays(Leave $leave, array $days): void
    {
        DB::table('employee_leave_days')->where('leave_id', $leave->id)->delete();

        foreach (array_chunk(array_keys($days), 200) as $chunk) {
            DB::table('employee_leave_days')->insert(array_map(fn ($date) => ['leave_id' => $leave->id, 'date' => $date, 'days' => $days[$date]], $chunk));
        }
    }

    public function isHead(Employee $e): bool
    {
        return (bool) $e->designation?->is_head;
    }

    /** the President of the active committee, who approves the head's own leave */
    public function president(): ?CommitteeMember
    {
        $committees = Committee::current()->where('term_starts_on', '<=', Committee::today())->orderByDesc('term_starts_on')->orderByDesc('id')->pluck('id');

        foreach ($committees as $id) {
            $member = CommitteeMember::where('committee_id', $id)->whereNull('left_on')->whereHas('position', fn ($q) => $q->where('is_head', true))->first();

            if ($member) {
                return $member;
            }
        }

        return null;
    }

    private function isSelf(User $user, Employee $e): bool
    {
        return $user->uid === $e->uid || ($e->email && strcasecmp($e->email, (string) $user->email) === 0);
    }

    /**
     * May this user record a decision on this person's leave? The head teacher (hr.leave_approve) decides for everyone
     * else; the head's own leave is the committee President's decision, entered by whoever manages the committees.
     * Nobody decides their own.
     */
    public function mayDecide(User $user, Employee $e): bool
    {
        return ! $this->isSelf($user, $e) && $user->canDo($this->isHead($e) ? 'hr.committees' : 'hr.leave_approve');
    }

    public function decide(User $user, Leave $leave, string $status, ?string $remarks): Leave
    {
        return DB::transaction(function () use ($user, $leave, $status, $remarks) {
            $employee = Employee::with('designation')->whereKey($leave->employee_id)->lockForUpdate()->firstOrFail();
            $leave = Leave::whereKey($leave->id)->lockForUpdate()->firstOrFail();

            abort_unless($this->mayDecide($user, $employee), 403);
            $leave->status === 'pending' || $this->fail('leave', 'This application has already been decided or cancelled.');
            $status === 'rejected' && trim((string) $remarks) === '' && $this->fail('remarks', 'Say why the leave is rejected.');

            if ($this->isHead($employee)) {
                $president = $this->president() ?? $this->fail('leave', 'There is no President in an active committee. Add one under HR → Committees first.');
                $approver = "{$president->name} (Committee President)";
            } else {
                $approver = $user->name;
            }

            if ($status === 'approved') {
                $employee->status === 'active' || $leave->ends_on->toDateString() <= $employee->left_on?->toDateString() || $this->fail('leave', 'This person has left.');
                // the calendar may have changed since the application was made
                $days = $this->days($leave->starts_on->toDateString(), $leave->ends_on->toDateString(), $leave->half_day);
                $days || $this->fail('leave', 'There is no longer a working day in these dates. Reject or cancel the application.');
                ($why = $this->short($employee, $leave->type, $days, false, $leave->id)) && $this->fail('leave', $why);
                $this->writeDays($leave, $days);
                $leave->days = array_sum($days);
            }

            $leave->fill(['status' => $status, 'remarks' => trim((string) $remarks) ?: null, 'approver' => $approver, 'decided_by' => $user->id, 'decided_at' => now()])->save();
            AuditLog::record($leave, "hr.leave_{$status}", ['approver' => $approver, 'remarks' => $remarks], $user->id);

            return $leave;
        });
    }

    /** only a pending application can be cancelled */
    public function cancel(User $user, Leave $leave): void
    {
        DB::transaction(function () use ($user, $leave) {
            $leave = Leave::whereKey($leave->id)->lockForUpdate()->firstOrFail();
            $leave->status === 'pending' || $this->fail('leave', 'Only a pending application can be cancelled.');
            $leave->update(['status' => 'cancelled', 'decided_by' => $user->id, 'decided_at' => now()]);
            AuditLog::record($leave, 'hr.leave_cancelled', [], $user->id);
        });
    }

    /** approved leaves that include today */
    public function today(): array
    {
        return DB::table('employee_leave_days as d')->join('employee_leaves as l', 'l.id', '=', 'd.leave_id')->join('employees as e', 'e.id', '=', 'l.employee_id')
            ->leftJoin('hr_options as o', 'o.id', '=', 'e.designation_id')->join('leave_types as t', 't.id', '=', 'l.leave_type_id')->leftJoin('employees as s', 's.id', '=', 'l.substitute_id')
            ->where('d.date', AcademicCalendar::today())->where('l.status', 'approved')->orderBy('e.kind', 'desc')->orderBy('e.name_en')
            ->get(['e.id', 'e.kind', 'e.name_en as name', 'o.name as designation', 't.name_en as type', 'l.ends_on', 'l.half_day', 's.name_en as substitute'])
            ->map(fn ($r) => ['id' => $r->id, 'kind' => $r->kind, 'name' => $r->name, 'designation' => $r->designation, 'type' => $r->type, 'until' => substr($r->ends_on, 0, 10),
                'half' => (bool) $r->half_day, 'substitute' => $r->substitute])->all();
    }
}
