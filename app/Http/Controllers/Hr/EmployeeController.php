<?php

namespace App\Http\Controllers\Hr;

use App\Models\AuditLog;
use App\Models\Hr\Employee;
use App\Models\Hr\EmployeeDocument;
use App\Models\Hr\HrOption;
use App\Models\Subject;
use App\Models\User;
use App\Services\Hr\Files;
use App\Services\Hr\Staffing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Teacher Management and Staff Management: the same screens, told apart by {kind} (teachers | staff). */
class EmployeeController extends Controller
{
    public function __construct(private Files $files)
    {
    }

    private function kind(string $kind): string
    {
        return $kind === 'teachers' ? 'teacher' : 'staff';
    }

    /** the person, who must belong to the section in the address */
    private function mine(string $kind, Employee $employee): Employee
    {
        abort_unless($employee->kind === $this->kind($kind), 404);

        return $employee;
    }

    public function current(Request $request, string $kind)
    {
        return $this->listing($request, $kind, false);
    }

    public function old(Request $request, string $kind)
    {
        return $this->listing($request, $kind, true);
    }

    private function listing(Request $request, string $kind, bool $old)
    {
        $user = $this->need($request, 'hr.view', 'hr.manage');
        $type = $this->kind($kind);
        $f = [
            'search' => mb_substr(trim((string) $request->input('search')), 0, 80),
            'designation' => (int) $request->input('designation') ?: '', 'subject' => (int) $request->input('subject') ?: '',
            'gender' => in_array($request->input('gender'), ['Male', 'Female', 'Other'], true) ? $request->input('gender') : '',
            'status' => $old && isset(Employee::LEFT[(string) $request->input('status')]) ? $request->input('status') : '',
            'incomplete' => $request->boolean('incomplete') ? 1 : '',
        ];

        $rows = Employee::query()->with(['designation:id,name', 'subject:id,name'])->where('kind', $type)
            ->when($old, fn ($q) => $q->where('status', '!=', 'active'), fn ($q) => $q->where('status', 'active'))
            ->when($f['search'] !== '', function ($q) use ($f) {
                $like = $this->like($f['search']);
                $q->where(fn ($w) => $w->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like)->orWhere('uid', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('mpo_index', 'like', $like));
            })
            ->when($f['designation'], fn ($q, $v) => $q->where('designation_id', $v))
            ->when($f['subject'], fn ($q, $v) => $q->where('subject_id', $v))
            ->when($f['gender'], fn ($q, $v) => $q->where('gender', $v))
            ->when($f['status'], fn ($q, $v) => $q->where('status', $v))
            ->when($f['incomplete'], fn ($q) => $q->where(fn ($w) => $w->whereNull('gender')->orWhereNull('phone')->orWhereNull('designation_id')->orWhereNull('joining_date')))
            ->when($old, fn ($q) => $q->orderByDesc('left_on'))->orderBy('name_en')->orderBy('id')
            ->paginate(25)->withQueryString()
            ->through(fn (Employee $e) => ['id' => $e->id, 'uid' => $e->uid, 'name' => $e->name_en, 'name_bn' => $e->name_bn, 'photo' => $e->photo, 'phone' => $e->phone,
                'designation' => $e->designation?->name, 'subject' => $e->subject?->name, 'joining_date' => $e->joining_date?->toDateString(), 'mpo_index' => $e->mpo_index,
                'status' => $e->status, 'left_on' => $e->left_on?->toDateString(), 'leaving_reason' => $e->leaving_reason, 'incomplete' => $e->incomplete, 'login' => (bool) $e->user_id]);

        return Inertia::render('Hr/People', [
            'kind' => $kind, 'old' => $old, 'filters' => $f, 'people' => $rows, 'leftStatuses' => Employee::LEFT,
            'designations' => HrOption::where('group', "{$type}_designation")->orderBy('sort_order')->get(['id', 'name']),
            'subjects' => $type === 'teacher' ? Subject::orderBy('name')->get(['id', 'name']) : [],
            'canManage' => $user->canDo('hr.manage'),
            'websiteFields' => Employee::websiteFieldsFor($type),
        ]);
    }

    /** one choice for all teachers (or all staff): which private details their website profiles show */
    public function websiteFields(Request $request, string $kind)
    {
        $this->need($request, 'hr.manage');
        $d = $request->validate(['fields' => ['present', 'array'], 'fields.*' => [Rule::in(Employee::WEBSITE_FIELDS)]]);
        Employee::setWebsiteFields($this->kind($kind), $d['fields']);

        return back()->with('success', 'Saved. It now applies to all ' . ($kind === 'teachers' ? 'teachers' : 'staff') . ' on the website.');
    }

    private function form(Request $request, string $kind, ?Employee $employee)
    {
        $user = $request->user();
        $type = $this->kind($kind);
        $money = $user->canDo('hr.salary');
        $data = null;

        if ($employee) {
            $data = $employee->only(['id', 'uid', 'name_en', 'name_bn', 'father_name', 'mother_name', 'gender', 'religion', 'blood_group', 'nid', 'phone', 'email', 'present_address', 'permanent_address',
                'photo', 'designation_id', 'subject_id', 'mpo_index', 'education', 'experience', 'whatsapp', 'website_fields', 'website_contact', 'show_on_website', 'website_contact', 'website_order', 'bio', ...($money ? Employee::MONEY : [])])
                + ['date_of_birth' => $employee->date_of_birth?->toDateString(), 'joining_date' => $employee->joining_date?->toDateString(), 'has_signature' => (bool) $employee->signature];
        }

        return Inertia::render('Hr/PersonForm', [
            'kind' => $kind, 'person' => $data, 'canSalary' => $money,
            'designations' => HrOption::choices("{$type}_designation", $employee?->designation_id),
            'subjects' => $type === 'teacher' ? Subject::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $employee?->subject_id))->orderBy('sort_order')->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function create(Request $request, string $kind)
    {
        $this->need($request, 'hr.manage');

        return $this->form($request, $kind, null);
    }

    public function edit(Request $request, string $kind, Employee $employee)
    {
        $this->need($request, 'hr.manage');

        return $this->form($request, $kind, $this->mine($kind, $employee));
    }

    private function save(Request $request, string $kind, Employee $employee, User $user): Employee
    {
        $type = $this->kind($kind);
        $this->tidy($request, 'name_en', 'name_bn', 'father_name', 'mother_name', 'designation_name');
        $request->merge(['nid' => preg_replace('/[\s-]+/', '', (string) $request->input('nid')) ?: null]);
        $money = $user->canDo('hr.salary');

        $rules = [
            'name_en' => ['required', 'string', 'max:150'], 'name_bn' => ['nullable', 'string', 'max:150'],
            'father_name' => ['nullable', 'string', 'max:150'], 'mother_name' => ['nullable', 'string', 'max:150'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:-15 years', 'after:1930-01-01'],
            'gender' => ['required', 'in:Male,Female,Other'], 'religion' => ['nullable', 'string', 'max:40'],
            'blood_group' => ['nullable', Rule::in(\App\Services\AdmissionForm::OPTIONS['blood_group'])],
            'nid' => ['nullable', 'regex:/^(\d{10}|\d{13}|\d{17})$/', Rule::unique('employees', 'nid')->ignore((int) $employee->id)],
            'phone' => ['required', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:150'],
            'present_address' => ['nullable', 'string', 'max:500'], 'permanent_address' => ['nullable', 'string', 'max:500'],
            'designation_id' => ['required_without:designation_name', 'nullable', 'integer', Rule::exists('hr_options', 'id')->where('group', "{$type}_designation")],
            'designation_name' => ['nullable', 'string', 'max:120'],
            'subject_id' => $type === 'teacher' ? ['nullable', 'integer', 'exists:subjects,id'] : ['prohibited'],
            'joining_date' => ['required', 'date_format:Y-m-d', 'after:1950-01-01', 'before_or_equal:+1 year', ...($request->filled('date_of_birth') ? ['after:date_of_birth'] : [])],
            'mpo_index' => ['nullable', 'string', 'max:30', Rule::unique('employees', 'mpo_index')->ignore((int) $employee->id)],
            'education' => ['nullable', 'array', 'max:12'],
            'education.*.degree' => ['required', 'string', 'max:100'], 'education.*.institution' => ['nullable', 'string', 'max:150'],
            'education.*.board' => ['nullable', 'string', 'max:100'], 'education.*.year' => ['nullable', 'integer', 'between:1950,' . (now()->year + 1)],
            'education.*.result' => ['nullable', 'string', 'max:50'],
            'photo' => ['nullable', 'file', 'max:' . (int) config('student.photo_max_kb', 2048)],
            'signature' => ['nullable', 'file', 'max:' . (int) config('student.photo_max_kb', 2048)],
            'experience' => ['nullable', 'string', 'max:500'], 'whatsapp' => ['nullable', 'string', 'max:20'],
            'website_fields' => ['sometimes', 'array'], 'website_fields.*' => [Rule::in([...Employee::WEBSITE_FIELDS, 'none'])],
            'show_on_website' => ['sometimes', 'boolean'], 'website_contact' => ['sometimes', 'boolean'], 'website_order' => ['nullable', 'integer', 'between:0,65000'], 'bio' => ['nullable', 'string', 'max:2000'],
        ];

        if ($money) {
            $amount = ['nullable', 'numeric', 'min:0', 'max:99999999'];
            $rules += [
                'pay_grade' => ['nullable', 'string', 'max:30'], 'basic_salary' => $amount, 'mpo_amount' => $amount, 'school_allowance' => $amount,
                'bank_name' => ['nullable', 'string', 'max:100'], 'bank_branch' => ['nullable', 'string', 'max:100'], 'bank_account_name' => ['nullable', 'string', 'max:150'],
                'bank_account_no' => ['nullable', 'string', 'max:40', 'regex:/^[0-9A-Za-z .\/-]+$/'],
            ];
        }

        if ($employee->exists && $employee->left_on && $request->input('joining_date') > $employee->left_on->toDateString()) {
            throw ValidationException::withMessages(['joining_date' => 'The joining date cannot be after the leaving date.']);
        }

        $d = $request->validate($rules, ['nid.regex' => 'The NID number has 10, 13 or 17 digits.']);
        $d['phone'] = $this->mobile($d['phone']);
        $d['education'] = array_values($d['education'] ?? []);
        if (array_key_exists('whatsapp', $d)) {
            $d['whatsapp'] = $this->mobile($d['whatsapp'], 'whatsapp');
        }
        if (isset($d['website_fields'])) {
            // "none" stands for an empty choice: a form cannot send an empty list
            $d['website_fields'] = array_values(array_diff($d['website_fields'], ['none']));
            $d['website_contact'] = (bool) array_intersect($d['website_fields'], ['phone', 'email']);
        }
        $d['website_order'] = (int) ($d['website_order'] ?? $employee->website_order);
        // a designation that was typed instead of picked: the one of that name, added to the list if it is new
        $typed = $d['designation_name'] ?? null;
        unset($d['photo'], $d['signature'], $d['designation_name']);

        $new = [];
        $old = [];

        try {
            if ($request->hasFile('photo')) {
                $old['public'] = $employee->photo;
                $d['photo'] = $new['public'] = $this->files->photo($request->file('photo'));
            }

            if ($request->hasFile('signature')) {
                $old['local'] = $employee->signature;
                $d['signature'] = $new['local'] = $this->files->signature($request->file('signature'));
            }

            DB::transaction(function () use ($employee, $d, $type, $user, $typed) {
                if (filled($typed)) {
                    $d['designation_id'] = HrOption::firstOrCreate(['group' => "{$type}_designation", 'name' => $typed])->id;
                }
                $created = ! $employee->exists;
                $employee->fill($d);
                $created && $employee->fill(['kind' => $type, 'status' => 'active', 'created_by' => $user->id]);
                // which fields changed, never their values: the trail must not become a second copy of private data
                $changed = array_keys($employee->getDirty());
                $employee->save();
                $changed && AuditLog::record($employee, $created ? 'hr.created' : 'hr.updated', ['fields' => $changed], $user->id);
                // the login shows the same name
                $employee->user_id && $employee->user?->forceFill(['name' => $employee->name_en])->save();
            });
        } catch (\Throwable $e) {
            foreach ($new as $disk => $path) {
                $this->files->delete($path, $disk);
            }

            throw $e;
        }

        foreach ($old as $disk => $path) {
            $this->files->delete($path, $disk);
        }

        return $employee;
    }

    public function store(Request $request, string $kind)
    {
        $user = $this->need($request, 'hr.manage');
        $e = $this->save($request, $kind, new Employee(), $user);

        return redirect()->route('hr.people.show', [$kind, $e])->with('success', "{$e->name_en} was added. ID {$e->uid}.");
    }

    public function update(Request $request, string $kind, Employee $employee)
    {
        $user = $this->need($request, 'hr.manage');
        $e = $this->save($request, $kind, $this->mine($kind, $employee), $user);

        return redirect()->route('hr.people.show', [$kind, $e])->with('success', 'Saved.');
    }

    /** Only a record nothing else refers to can be deleted (a wrong entry). Anyone with a history goes to the old list. */
    public function destroy(Request $request, string $kind, Employee $employee)
    {
        $user = $this->need($request, 'hr.manage');
        $e = $this->mine($kind, $employee);

        $links = DB::select('select TABLE_NAME t, COLUMN_NAME c from information_schema.KEY_COLUMN_USAGE where REFERENCED_TABLE_SCHEMA = database() and REFERENCED_TABLE_NAME = ?', ['employees']);
        $used = $e->user_id || collect($links)->contains(fn ($l) => DB::table($l->t)->where($l->c, $e->id)->exists());

        if ($used) {
            return back()->with('error', "{$e->name_en} has a login, classes or other records, so they cannot be deleted. Open the profile and move them to the old list instead.");
        }

        DB::transaction(function () use ($e, $user) {
            AuditLog::record($e, 'hr.deleted', [], $user->id);
            $e->delete();
        });
        $this->files->delete($e->photo, 'public');
        $this->files->delete($e->signature);

        return redirect()->route('hr.people.current', $kind)->with('success', "{$e->name_en} was deleted.");
    }

    public function show(Request $request, string $kind, Employee $employee, Staffing $staffing)
    {
        $user = $this->need($request, 'hr.view', 'hr.manage');
        $e = $this->mine($kind, $employee)->load(['designation:id,name', 'subject:id,name', 'documents', 'trainings']);
        $manage = $user->canDo('hr.manage');
        $money = $user->canDo('hr.salary');

        $data = $e->only(['id', 'uid', 'name_en', 'name_bn', 'father_name', 'mother_name', 'gender', 'religion', 'blood_group', 'phone', 'email', 'present_address', 'permanent_address',
            'photo', 'mpo_index', 'education', 'experience', 'whatsapp', 'status', 'leaving_reason', ...($money ? Employee::MONEY : [])]) + [
                'nid' => $e->nid && ! $manage ? str_repeat('•', strlen($e->nid) - 4) . substr($e->nid, -4) : $e->nid,
                'designation' => $e->designation?->name, 'subject' => $e->subject?->name, 'has_signature' => (bool) $e->signature,
                'date_of_birth' => $e->date_of_birth?->toDateString(), 'joining_date' => $e->joining_date?->toDateString(), 'left_on' => $e->left_on?->toDateString(),
            ];

        $accounts = $manage && $user->canDo('users.manage');
        // salary still owed and advances not repaid, for those who see payroll
        $owing = $user->canDo('payroll.view') || $user->canDo('payroll.manage') ? \App\Services\Payroll\Loans::settlement($e) : null;

        return Inertia::render('Hr/Person', [
            'kind' => $kind, 'person' => $data + ['incomplete' => $e->incomplete, 'show_on_website' => $e->show_on_website], 'leftStatuses' => Employee::LEFT,
            'login' => $e->user ? ['email' => $e->user->email, 'role' => $e->user->role, 'status' => $e->user->status] : null,
            'workload' => $manage ? $staffing->workload($e) : null,
            'owing' => $owing && ((float) $owing['loan_due'] > 0 || (float) $owing['salary_due'] > 0) ? ['loan' => $owing['loan_due'], 'salary' => $owing['salary_due']] : null,
            'roles' => $accounts && ! $e->user ? \App\Models\Role::query()->when(! $user->isAdmin(), fn ($q) => $q->where('slug', '!=', User::ROLE_ADMIN))->orderBy('name')->get(['slug', 'name']) : [],
            // files hold private details, so only those who manage records may open them
            'documents' => $manage ? $e->documents->map(fn ($d) => ['id' => $d->id, 'title' => $d->title, 'file_name' => $d->file_name, 'added' => $d->created_at?->toDateString()]) : [],
            'trainings' => $e->trainings->map(fn ($t) => $t->only(['id', 'name', 'organizer', 'duration', 'venue', 'is_master_trainer', 'certificate_name'])
                + ['starts_on' => $t->starts_on->toDateString(), 'ends_on' => $t->ends_on->toDateString()]),
            'can' => ['manage' => $manage, 'salary' => $money, 'accounts' => $accounts],
        ]);
    }

    /**
     * Move a person between current and old; nothing is ever deleted. Leaving hands back their class duty, subjects and
     * periods, and (unless told otherwise) switches their login off.
     */
    public function status(Request $request, string $kind, Employee $employee, Staffing $staffing)
    {
        $user = $this->need($request, 'hr.manage');
        $e = $this->mine($kind, $employee);
        $d = $request->validate([
            'status' => ['required', Rule::in(['active', ...array_keys(Employee::LEFT)])],
            'left_on' => ['exclude_if:status,active', 'required', 'date_format:Y-m-d', ...($e->joining_date ? ['after_or_equal:' . $e->joining_date->toDateString()] : []), 'before_or_equal:today'],
            'leaving_reason' => ['exclude_if:status,active', 'required', 'string', 'max:500'],
            'login' => ['sometimes', 'boolean'],              // leaving: switch it off; returning: switch it on again
        ]);
        $leaving = $d['status'] !== 'active';
        $switch = (bool) ($d['login'] ?? $leaving);
        unset($d['login']);

        if ($leaving && $switch && $e->user_id === $user->id) {
            throw ValidationException::withMessages(['status' => 'You cannot switch off your own login.']);
        }

        if ($leaving && $switch && $e->user?->isAdmin() && ! $user->isAdmin()) {
            throw ValidationException::withMessages(['status' => 'Only an administrator can switch off an administrator account.']);
        }

        DB::transaction(function () use ($e, $d, $user, $leaving, $switch, $staffing) {
            $before = $e->only(['status', 'left_on', 'leaving_reason']);
            $e->update($leaving ? $d : ['status' => 'active', 'left_on' => null, 'leaving_reason' => null]);
            $leaving && $staffing->release($e, $d['left_on'], $user);
            $switch && $e->user?->forceFill(['status' => $leaving ? User::STATUS_INACTIVE : User::STATUS_ACTIVE])->save();
            AuditLog::record($e, 'hr.status', ['from' => $before, 'to' => $d, 'login_changed' => $switch && $e->user_id], $user->id);
        });

        return back()->with('success', $leaving ? "{$e->name_en} moved to the old list." : "{$e->name_en} is back among the current " . ($e->kind === 'teacher' ? 'teachers' : 'staff') . '.');
    }

    public function login(Request $request, string $kind, Employee $employee, Staffing $staffing)
    {
        $user = $this->need($request, 'hr.manage');
        abort_unless($user->canDo('users.manage'), 403);
        $e = $this->mine($kind, $employee);
        $d = $request->validate([
            'email' => ['required', 'email', 'max:150'], 'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'role' => ['required', Rule::exists('roles', 'slug'), ...($user->isAdmin() ? [] : [Rule::notIn([User::ROLE_ADMIN])])],
        ]);
        $account = $staffing->giveLogin($e, $d, $user);

        return back()->with('success', "{$e->name_en} can now sign in as {$account->email}.");
    }

    public function signature(Request $request, string $kind, Employee $employee)
    {
        $this->need($request, 'hr.manage');

        return $this->files->download($this->mine($kind, $employee)->signature, "signature-{$employee->uid}.png");
    }

    public function storeDocument(Request $request, string $kind, Employee $employee)
    {
        $user = $this->need($request, 'hr.manage');
        $e = $this->mine($kind, $employee);
        $d = $request->validate(['title' => ['required', 'string', 'max:150'], 'file' => ['required', ...Files::DOCUMENT_RULES]]);

        if ($e->documents()->count() >= 40) {
            return back()->withErrors(['file' => 'This person already has 40 documents. Remove one first.']);
        }

        [$path, $name] = $this->files->document($request->file('file'));
        $e->documents()->create(['title' => $d['title'], 'path' => $path, 'file_name' => $name, 'uploaded_by' => $user->id]);
        AuditLog::record($e, 'hr.document_added', ['title' => $d['title']], $user->id);

        return back()->with('success', 'Document uploaded.');
    }

    public function document(Request $request, string $kind, Employee $employee, EmployeeDocument $document)
    {
        $this->need($request, 'hr.manage');
        abort_unless($document->employee_id === $this->mine($kind, $employee)->id, 404);

        return $this->files->download($document->path, $document->file_name);
    }

    public function destroyDocument(Request $request, string $kind, Employee $employee, EmployeeDocument $document)
    {
        $user = $this->need($request, 'hr.manage');
        abort_unless($document->employee_id === $this->mine($kind, $employee)->id, 404);
        $document->delete();
        $this->files->delete($document->path);
        AuditLog::record($employee, 'hr.document_removed', ['title' => $document->title], $user->id);

        return back()->with('success', 'Document removed.');
    }
}
