<?php

namespace App\Http\Controllers\Hr;

use App\Models\AuditLog;
use App\Models\Hr\Committee;
use App\Models\Hr\CommitteeMember;
use App\Models\Hr\Employee;
use App\Models\Hr\HrOption;
use App\Models\Hr\Meeting;
use App\Services\Hr\Files;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Managing Committee, Governing Body and Ad-hoc Committee: committees, members and meetings. */
class CommitteeController extends Controller
{
    public function __construct(private Files $files)
    {
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function line(Committee $c): array
    {
        return ['id' => $c->id, 'type' => $c->type->name, 'type_id' => $c->type_id, 'formed_on' => $c->formed_on->toDateString(), 'term_starts_on' => $c->term_starts_on->toDateString(),
            'term_ends_on' => $c->term_ends_on->toDateString(), 'memo_no' => $c->memo_no, 'document' => $c->approval_document_name, 'status' => $c->status, 'state' => $c->state(),
            'days_left' => $c->daysLeft(), 'dissolved_on' => $c->dissolved_on?->toDateString(), 'note' => $c->note];
    }

    /**
     * Committees whose term ends soon (or has just ended) and that no later committee of the same type replaces.
     * Each type says how many days ahead to remind.
     */
    private function expiring(): array
    {
        $all = Committee::with('type')->where('status', '!=', 'dissolved')->get();

        return $all->filter(function (Committee $c) use ($all) {
            $left = $c->daysLeft();

            return $c->status === 'active' && $left <= (int) ($c->type->remind_days ?? 60) && $left >= -180
                && ! $all->contains(fn ($o) => $o->type_id === $c->type_id && $o->term_ends_on->gt($c->term_ends_on));
        })->sortBy('term_ends_on')->map(fn ($c) => ['id' => $c->id, 'type' => $c->type->name, 'ends_on' => $c->term_ends_on->toDateString(), 'days_left' => $c->daysLeft()])->values()->all();
    }

    public function reminders(Request $request)
    {
        $this->need($request, 'hr.view', 'hr.committees');

        return response()->json($this->expiring());
    }

    public function index(Request $request)
    {
        $user = $this->need($request, 'hr.view', 'hr.committees');
        $archive = $request->input('view') === 'archive';
        $type = (int) $request->input('type') ?: '';
        $committees = Committee::with('type')->withCount(['members' => fn ($q) => $q->whereNull('left_on'), 'meetings'])
            ->when($type, fn ($q) => $q->where('type_id', $type))
            ->when($archive, fn ($q) => $q->where(fn ($w) => $w->where('status', '!=', 'active')->orWhere('term_ends_on', '<', Committee::today())), fn ($q) => $q->current())
            ->orderByDesc('term_starts_on')->orderByDesc('id')->get();

        return Inertia::render('Hr/Committees', [
            'view' => $archive ? 'archive' : 'current', 'type' => $type,
            'committees' => $committees->map(fn ($c) => $this->line($c) + ['members' => $c->members_count, 'meetings' => $c->meetings_count]),
            'types' => HrOption::choices('committee_type'), 'reminders' => $this->expiring(), 'canManage' => $user->canDo('hr.committees'),
        ]);
    }

    private function save(Request $request, Committee $committee): Committee
    {
        $user = $this->need($request, 'hr.committees');
        $d = $request->validate([
            'type_id' => ['required', 'integer', Rule::exists('hr_options', 'id')->where('group', 'committee_type')],
            'formed_on' => ['required', 'date_format:Y-m-d', 'after:1950-01-01'],
            'term_starts_on' => ['required', 'date_format:Y-m-d', 'after:1950-01-01'],
            'term_ends_on' => ['nullable', 'date_format:Y-m-d', 'after:term_starts_on'],
            'memo_no' => ['nullable', 'string', 'max:150'], 'note' => ['nullable', 'string', 'max:500'],
            'status' => ['required', 'in:active,expired,dissolved'],
            'dissolved_on' => ['exclude_unless:status,dissolved', 'required', 'date_format:Y-m-d', 'after_or_equal:formed_on', 'before_or_equal:today'],
            'approval_document' => ['nullable', ...Files::DOCUMENT_RULES],
        ]);
        unset($d['approval_document']);

        if (empty($d['term_ends_on'])) {
            $months = HrOption::find($d['type_id'])->term_months ?? $this->fail('term_ends_on', 'Give the end of the term: this type has no term length set.');
            $d['term_ends_on'] = Carbon::parse($d['term_starts_on'])->addMonthsNoOverflow($months)->subDay()->toDateString();
        }

        $d['dissolved_on'] = $d['status'] === 'dissolved' ? $d['dissolved_on'] : null;
        $old = null;

        if ($request->hasFile('approval_document')) {
            $old = $committee->approval_document;
            [$d['approval_document'], $d['approval_document_name']] = $this->files->document($request->file('approval_document'));
        }

        $created = ! $committee->exists;
        $committee->fill($d)->save();
        $this->files->delete($old);
        AuditLog::record($committee, $created ? 'committee.created' : 'committee.updated', ['status' => $committee->status, 'term_ends_on' => $d['term_ends_on']], $user->id);

        return $committee;
    }

    public function store(Request $request)
    {
        $c = $this->save($request, new Committee());

        return redirect()->route('hr.committees.show', $c)->with('success', 'Committee created. Now add its members.');
    }

    public function update(Request $request, Committee $committee)
    {
        $this->save($request, $committee);

        return back()->with('success', 'Committee saved.');
    }

    /** only a committee entered by mistake: one with members or meetings is history and stays */
    public function destroy(Request $request, Committee $committee)
    {
        $user = $this->need($request, 'hr.committees');

        if ($committee->members()->exists() || $committee->meetings()->exists()) {
            $this->fail('committee', 'A committee with members or meetings is kept as history. Mark it dissolved instead.');
        }

        AuditLog::record($committee, 'committee.deleted', [], $user->id);
        $committee->delete();
        $this->files->delete($committee->approval_document);

        return redirect()->route('hr.committees')->with('success', 'Committee deleted.');
    }

    public function show(Request $request, Committee $committee)
    {
        $user = $this->need($request, 'hr.view', 'hr.committees');
        $manage = $user->canDo('hr.committees');
        $members = $committee->members()->with(['position', 'category'])->get()
            ->sortBy(fn ($m) => [$m->left_on ? 1 : 0, $m->position->sort_order, $m->name])->values();
        $attendance = DB::table('committee_attendance')->whereIn('meeting_id', $committee->meetings()->pluck('id'))->get(['meeting_id', 'member_id', 'present'])->groupBy('meeting_id');

        return Inertia::render('Hr/Committee', [
            'committee' => $this->line($committee->load('type')),
            'members' => $members->map(fn (CommitteeMember $m) => ['id' => $m->id, 'name' => $m->name, 'photo' => $m->photo, 'phone' => $m->phone, 'employee_id' => $m->employee_id,
                'nid' => $m->nid && ! $manage ? '••••' . substr($m->nid, -4) : $m->nid, 'address' => $m->address, 'position_id' => $m->position_id, 'position' => $m->position->name,
                'category_id' => $m->category_id, 'category' => $m->category->name, 'left_on' => $m->left_on?->toDateString()]),
            'meetings' => $committee->meetings->map(fn (Meeting $x) => ['id' => $x->id, 'held_on' => $x->held_on->toDateString(), 'agenda' => $x->agenda, 'minutes' => $x->minutes,
                'resolutions' => $x->resolutions, 'document' => $x->document_name, 'attendance' => ($attendance[$x->id] ?? collect())->mapWithKeys(fn ($a) => [$a->member_id => (bool) $a->present])->all() ?: (object) []]),
            'types' => HrOption::choices('committee_type', $committee->type_id),
            'positions' => HrOption::choices('position'), 'categories' => HrOption::choices('member_category'),
            'teachers' => $manage ? Employee::where('kind', 'teacher')->where('status', 'active')->orderBy('name_en')
                ->get(['id', 'uid', 'name_en', 'phone', 'nid', 'present_address', 'photo']) : [],
            'canManage' => $manage,
        ]);
    }

    // ---- members ---------------------------------------------------------------------------------------------------

    private function saveMember(Request $request, Committee $committee, CommitteeMember $member)
    {
        $user = $this->need($request, 'hr.committees');
        $this->tidy($request, 'name');
        $request->merge(['nid' => preg_replace('/[\s-]+/', '', (string) $request->input('nid')) ?: null]);
        $d = $request->validate([
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('kind', 'teacher')],
            'name' => ['required_without:employee_id', 'nullable', 'string', 'max:150'], 'phone' => ['nullable', 'string', 'max:20'],
            'nid' => ['nullable', 'regex:/^(\d{10}|\d{13}|\d{17})$/'], 'address' => ['nullable', 'string', 'max:500'],
            'position_id' => ['required', 'integer', Rule::exists('hr_options', 'id')->where('group', 'position')],
            'category_id' => ['required', 'integer', Rule::exists('hr_options', 'id')->where('group', 'member_category')],
            'left_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:' . $committee->formed_on->toDateString(), 'before_or_equal:today'],
            'photo' => ['nullable', 'file', 'max:' . (int) config('student.photo_max_kb', 2048)],
        ], ['nid.regex' => 'The NID number has 10, 13 or 17 digits.', 'name.required_without' => 'Give the member\'s name.']);
        unset($d['photo']);
        $teacher = ! empty($d['employee_id']) ? Employee::find($d['employee_id']) : null;

        if ($teacher) {
            HrOption::find($d['category_id'])->links_teacher || $this->fail('employee_id', 'This member category is not filled from teacher records.');
            // the teacher record fills whatever was left empty
            $d['name'] = ($d['name'] ?? null) ?: $teacher->name_en;
            $d['phone'] = ($d['phone'] ?? null) ?: $teacher->phone;
            $d['nid'] = $d['nid'] ?: $teacher->nid;
            $d['address'] = ($d['address'] ?? null) ?: $teacher->present_address;
        }

        $d['employee_id'] = $teacher?->id;
        $d['phone'] = $this->mobile($d['phone'] ?? null);
        $old = null;

        if ($request->hasFile('photo')) {
            $old = $member->photo;
            $d['photo'] = $this->files->photo($request->file('photo'));
        }

        DB::transaction(function () use ($committee, $member, $d, $teacher) {
            Committee::whereKey($committee->id)->lockForUpdate()->first();
            $others = $committee->members()->whereNull('left_on')->where('id', '!=', (int) $member->id);

            if (empty($d['left_on'])) {
                $position = HrOption::find($d['position_id']);
                $position->is_single && (clone $others)->where('position_id', $position->id)->exists()
                    && $this->fail('position_id', "The committee already has a {$position->name}. Mark that member as left, or change their position, first.");
                $teacher && (clone $others)->where('employee_id', $teacher->id)->exists() && $this->fail('employee_id', 'This teacher is already a member.');
            }

            $member->fill($d + ['committee_id' => $committee->id])->save();
        });

        // a teacher's photo is the teacher record's file: only this module's own member uploads are removed
        $old && $this->files->delete($old, 'public');
        AuditLog::record($committee, 'hr.member_saved', ['member' => $member->name], $user->id);

        return back()->with('success', "{$member->name} saved.");
    }

    public function storeMember(Request $request, Committee $committee)
    {
        return $this->saveMember($request, $committee, new CommitteeMember());
    }

    public function updateMember(Request $request, Committee $committee, CommitteeMember $member)
    {
        abort_unless($member->committee_id === $committee->id, 404);

        return $this->saveMember($request, $committee, $member);
    }

    public function destroyMember(Request $request, Committee $committee, CommitteeMember $member)
    {
        $user = $this->need($request, 'hr.committees');
        abort_unless($member->committee_id === $committee->id, 404);

        if (DB::table('committee_attendance')->where('member_id', $member->id)->exists()) {
            $this->fail('member', 'This member appears in meeting attendance. Give the date they left instead.');
        }

        $member->delete();
        $this->files->delete($member->photo, 'public');
        AuditLog::record($committee, 'hr.member_removed', ['member' => $member->name], $user->id);

        return back()->with('success', 'Member removed.');
    }

    // ---- meetings --------------------------------------------------------------------------------------------------

    private function saveMeeting(Request $request, Committee $committee, Meeting $meeting)
    {
        $user = $this->need($request, 'hr.committees');
        $d = $request->validate([
            'held_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . $committee->formed_on->toDateString(), 'before_or_equal:+1 year'],
            'agenda' => ['required', 'string', 'max:5000'], 'minutes' => ['nullable', 'string', 'max:30000'], 'resolutions' => ['nullable', 'string', 'max:30000'],
            'document' => ['nullable', ...Files::DOCUMENT_RULES],
            'attendance' => ['nullable', 'array', 'max:100'], 'attendance.*' => ['boolean'],
        ]);
        $attendance = $d['attendance'] ?? [];
        unset($d['document'], $d['attendance']);

        $valid = $committee->members()->pluck('id')->flip();
        array_diff_key($attendance, $valid->all()) === [] || $this->fail('attendance', 'The attendance list has someone who is not a member.');
        $old = null;

        if ($request->hasFile('document')) {
            $old = $meeting->document;
            [$d['document'], $d['document_name']] = $this->files->document($request->file('document'));
        }

        DB::transaction(function () use ($committee, $meeting, $d, $attendance) {
            $meeting->fill($d + ['committee_id' => $committee->id])->save();
            DB::table('committee_attendance')->where('meeting_id', $meeting->id)->delete();
            DB::table('committee_attendance')->insert(collect($attendance)->map(fn ($present, $id) => ['meeting_id' => $meeting->id, 'member_id' => (int) $id, 'present' => (bool) $present])->values()->all());
        });

        $this->files->delete($old);
        AuditLog::record($committee, 'hr.meeting_saved', ['held_on' => $d['held_on']], $user->id);

        return back()->with('success', 'Meeting saved.');
    }

    public function storeMeeting(Request $request, Committee $committee)
    {
        return $this->saveMeeting($request, $committee, new Meeting());
    }

    public function updateMeeting(Request $request, Committee $committee, Meeting $meeting)
    {
        abort_unless($meeting->committee_id === $committee->id, 404);

        return $this->saveMeeting($request, $committee, $meeting);
    }

    // ---- documents -------------------------------------------------------------------------------------------------

    public function approval(Request $request, Committee $committee)
    {
        $this->need($request, 'hr.view', 'hr.committees');

        return $this->files->download($committee->approval_document, $committee->approval_document_name);
    }

    public function minutes(Request $request, Committee $committee, Meeting $meeting)
    {
        $this->need($request, 'hr.view', 'hr.committees');
        abort_unless($meeting->committee_id === $committee->id, 404);

        return $this->files->download($meeting->document, $meeting->document_name);
    }
}
