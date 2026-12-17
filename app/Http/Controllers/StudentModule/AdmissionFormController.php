<?php

namespace App\Http\Controllers\StudentModule;

use App\Exceptions\DuplicateStudentException;
use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Services\AdmissionForm;
use App\Services\StudentRegistry;
use App\Support\Normalize;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * The admission form at the office: a new admission, an update of a student's details, or a re-admission,
 * saved at once (the same rules as Student Entry: duplicates, protected fields, roll per class). Also the
 * form's settings (which fields, the online switch) and the printouts, blank or filled.
 */
class AdmissionFormController extends Controller
{
    public function __construct(private AdmissionForm $form, private StudentRegistry $registry)
    {
    }

    private function sessions(): array
    {
        return SchoolClass::query()->distinct()->orderByDesc('academic_year')->pluck('academic_year')->map(fn ($y) => (string) $y)->all() ?: [(string) now()->year];
    }

    private function classOptions(string $session): array
    {
        return SchoolClass::where('academic_year', $session)->where('status', 'active')->get()
            ->sort([\App\Models\SchoolClass::class, 'compare'])
            ->map(fn ($c) => ['id' => $c->id, 'label' => $c->full_label, 'shift_id' => $c->shift_id, 'medium_id' => $c->medium_id])->values()->all();
    }

    private function latest(StudentProfile $p): ?Student
    {
        return $p->enrollments()->with('schoolClass')->orderByDesc('academic_year')->first();
    }

    /** an existing student the user may work on, with the ability the kind needs */
    private function studentFor(Request $request, int $profileId, string $ability): StudentProfile
    {
        $profile = StudentProfile::findOrFail($profileId);
        $latest = $this->latest($profile);
        abort_unless($latest && $request->user()->canDo($ability, $latest->class_id), 403);

        return $profile;
    }

    public function show(Request $request)
    {
        $user = $request->user();
        $kind = in_array($request->input('kind'), AdmissionForm::KINDS, true) ? $request->input('kind') : 'new';
        $sessions = $this->sessions();
        $session = in_array((string) $request->input('session'), $sessions, true) ? (string) $request->input('session') : $sessions[0];

        $student = null;

        if ($kind !== 'new' && $request->filled('profile')) {
            $profile = $this->studentFor($request, $request->integer('profile'), $kind === 'update' ? 'students.edit' : 'students.view');
            $latest = $this->latest($profile);
            $student = ['id' => $profile->id, 'code' => $profile->code, 'name' => $profile->name_en, 'class' => $latest?->schoolClass?->full_label,
                        'session' => (string) $latest?->academic_year, 'values' => $this->form->valuesOf($profile, $user),
                        'brn_masked' => $user->canDo('students.view_full_brn') ? null : Normalize::maskBrn($profile->brn)];
        }

        return Inertia::render('StudentModule/AdmissionForm', [
            'kind' => $kind,
            'settings' => $this->form->settings(),
            'fields' => $this->form->shown(),
            'sessions' => $sessions,
            'session' => $session,
            'classes' => $this->classOptions($session),
            'shifts' => \App\Models\Shift::active()->ordered()->get(['id', 'name']),
            'mediums' => \App\Models\Medium::active()->ordered()->get(['id', 'name']),
            'student' => $student,
            'saved' => session('admission_saved'),
            'duplicate' => session('duplicate'),
            'landing' => route('admission.show'),
            'can' => [
                'new' => $user->canDo('students.create'), 'update' => $user->canDo('students.edit'), 'readmit' => $user->canDo('students.create'),
                'settings' => $user->canDo('students.online_admission'), 'override_duplicate' => $user->canDo('students.override_duplicate'),
                'approve_change' => $user->canDo('students.approve_change'),
            ],
        ]);
    }

    /** students for the "which student?" search of an update or re-admission (indexed lookups, a few at most) */
    public function find(Request $request)
    {
        $term = trim((string) $request->input('q'));

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $digits = preg_replace('/\D+/', '', $term);

        $rows = Student::query()->visibleTo($request->user(), 'students.view')
            ->join('student_profiles as p', 'p.id', '=', 'students.profile_id')
            ->join('classes as c', 'c.id', '=', 'students.class_id')
            ->where(fn ($q) => $q->where('p.code', $term)
                ->orWhere('p.name_normalized', 'like', Normalize::name($term) . '%')
                ->when(strlen($digits) >= 7, fn ($w) => $w->orWhere('p.guardian_mobile_norm', Normalize::mobile($digits))))
            ->orderByDesc('students.academic_year')
            ->limit(30)
            ->get(['students.profile_id', 'students.academic_year', 'p.code', 'p.name_en', 'c.class_name', 'c.section'])
            ->unique('profile_id')->take(8)->values();

        return response()->json($rows->map(fn ($r) => [
            'id' => $r->profile_id, 'code' => $r->code, 'name' => $r->name_en,
            'class' => trim($r->class_name . ($r->section ? " ({$r->section})" : '')), 'session' => (string) $r->academic_year,
        ]));
    }

    public function store(Request $request)
    {
        $kind = $request->validate(['kind' => ['required', Rule::in(AdmissionForm::KINDS)]])['kind'];
        $user = $request->user();

        $rules = $this->form->rules($kind) + [
            'override_reason' => ['nullable', 'string', 'max:500'],
            'change_reason' => ['nullable', 'string', 'max:500'],
        ];

        if ($kind !== 'new') {
            $rules['profile_id'] = ['required', 'integer'];
        }

        if ($kind !== 'update') {
            // the chosen class must be one of the chosen medium and shift
            $chosen = array_filter(['shift_id' => $request->integer('shift_id'), 'medium_id' => $request->integer('medium_id')]);
            $rules['shift_id'] = ['nullable', 'integer', 'exists:shifts,id'];
            $rules['medium_id'] = ['nullable', 'integer', 'exists:mediums,id'];
            $rules['class_id'] = ['required', 'integer', Rule::exists('classes', 'id')->where(fn ($q) => $q->where($chosen))];
            $rules['roll_number'] = ['nullable', 'string', 'max:50'];
        }

        $d = $request->validate($rules, ['class_id.required' => __('student.class_required'), 'class_id.exists' => __('student.class_not_in_shift')]);
        $data = $this->form->pick($d, $kind);

        try {
            if ($kind === 'new') {
                abort_unless($user->canDo('students.create', (int) $d['class_id']), 403);
                $student = $this->registry->admit($data + ['class_id' => $d['class_id'], 'roll_number' => $d['roll_number'] ?? null], $user, 'entry', $d['override_reason'] ?? null);
                $message = __('student.saved_named', ['name' => $student->student_name, 'code' => $student->student_id]);
                $profileId = $student->profile_id;
            } else {
                $profile = $this->studentFor($request, (int) $d['profile_id'], $kind === 'update' ? 'students.edit' : 'students.view');
                // a re-admission also saves corrected details, but only for someone who may edit students
                $changes = $kind === 'readmit'
                    ? ($user->canDo('students.edit', $this->latest($profile)?->class_id) ? array_filter($data, fn ($v) => $v !== null && $v !== '') : [])
                    : $data;
                $result = $changes ? $this->registry->update($profile, $changes, $user, $d['change_reason'] ?? null, $d['override_reason'] ?? null) : ['applied' => [], 'requested' => []];
                $message = $kind === 'update' ? __('student.updated') : '';

                if ($kind === 'readmit') {
                    abort_unless($user->canDo('students.create', (int) $d['class_id']), 403);
                    $student = $this->registry->enroll($profile->fresh(), ['class_id' => $d['class_id'], 'roll_number' => $d['roll_number'] ?? null]);
                    $message = __('student.form_readmitted', ['name' => $profile->name_en, 'class' => $student->schoolClass?->full_label, 'session' => $student->academic_year]);
                }

                if ($result['requested']) {
                    $message .= ' ' . __('student.sent_for_approval', ['count' => count($result['requested'])]);
                }

                $profileId = $profile->id;
            }
        } catch (DuplicateStudentException $e) {
            return back()->withErrors(['duplicate' => $e->getMessage()])->with('duplicate', $e->summary())->withInput();
        } catch (AuthorizationException $e) {
            return back()->withErrors(['protected' => $e->getMessage()])->withInput();
        }

        return redirect()->route('sm.admission-form.show', ['kind' => $kind])
            ->with('success', trim($message))
            ->with('admission_saved', ['profile_id' => $profileId, 'kind' => $kind]);
    }

    public function saveSettings(Request $request)
    {
        abort_unless($request->user()->canDo('students.online_admission'), 403);

        $d = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'title_bn' => ['nullable', 'string', 'max:150'], 'intro' => ['nullable', 'string', 'max:2000'],
            'fields' => ['present', 'array'], 'fields.*.show' => ['boolean'], 'fields.*.required' => ['boolean'],
            'online_enabled' => ['boolean'], 'online_kinds' => ['array'], 'online_kinds.*' => [Rule::in(AdmissionForm::KINDS)],
        ]);

        $this->form->save($d, $request->user());

        return back()->with('success', __('student.form_settings_saved'));
    }

    /** the form on A4: blank (to fill in by hand), or filled with a student's details */
    public function print(Request $request)
    {
        $kind = in_array($request->input('kind'), AdmissionForm::KINDS, true) ? $request->input('kind') : 'new';
        $values = [];
        $student = null;

        if ($request->filled('profile')) {
            $profile = $this->studentFor($request, $request->integer('profile'), 'students.view');
            $values = $this->form->valuesOf($profile, $request->user());
            $values['brn'] ??= Normalize::maskBrn($profile->brn);
            $latest = $this->latest($profile);
            $student = ['code' => $profile->code, 'class' => $latest?->schoolClass?->full_label, 'session' => (string) $latest?->academic_year, 'roll' => $latest?->roll_number, 'photo' => $profile->photo,
                'shift' => $latest?->schoolClass?->shift_name, 'medium' => $latest?->schoolClass?->medium_name];
        }

        return $this->printView($request, $kind, $values, $student);
    }

    /** shared by the office and the public landing page (which prints blank forms only) */
    /** `$public`: the blank form of the website, where the section and the roll are left to the office */
    public static function printView(Request $request, string $kind, array $values = [], ?array $student = null, bool $public = false)
    {
        $form = app(AdmissionForm::class);
        $info = app(\App\Services\TabulationBuilder::class)->school();
        $asked = in_array($request->input('orientation'), ['portrait', 'landscape'], true) ? $request->input('orientation') : 'auto';

        return view('print.admission-form', [
            'settings' => $form->settings(), 'fields' => $form->shown(), 'kind' => $kind, 'values' => $values, 'student' => $student,
            'public' => $public, 'labels' => trans('student.fields'), 'school' => $info, 'frameColor' => $info['color'], 'hasLogo' => (bool) $info['logo'],
            'asked' => $asked, 'orientation' => $asked === 'auto' ? 'portrait' : $asked, 'keep' => $request->except('orientation'),
        ]);
    }
}
