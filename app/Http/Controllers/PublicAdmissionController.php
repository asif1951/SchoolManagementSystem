<?php

namespace App\Http\Controllers;

use App\Http\Controllers\StudentModule\AdmissionFormController;
use App\Models\SchoolClass;
use App\Models\StudentProfile;
use App\Services\AdmissionForm;
use App\Services\OnlineAdmissionService;
use App\Support\Normalize;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * The admission form's public landing page: the same form as the office, sent online as an application the
 * office approves. A new admission needs nothing more; an update or a re-admission first proves the student:
 * the student ID and the guardian's mobile must both match. Only then are the student's details shown (never
 * the birth registration number), and the application is tied to that student by the server, not the browser.
 */
class PublicAdmissionController extends Controller
{
    private const VERIFIED = 'admission_form.verified';
    private const VERIFIED_MINUTES = 30;

    public function __construct(private AdmissionForm $form)
    {
    }

    private function session(): string
    {
        return (string) (SchoolClass::max('academic_year') ?: now()->year);
    }

    /** the sessions someone can apply for: this year's and later ones that have classes (else the latest there is) */
    private function openSessions(): array
    {
        $years = SchoolClass::where('status', 'active')->where('academic_year', '>=', (string) now()->year)
            ->distinct()->orderByDesc('academic_year')->pluck('academic_year')->map(fn ($y) => (string) $y)->all();

        return $years ?: [$this->session()];
    }

    private function verifiedProfile(Request $request): ?StudentProfile
    {
        $v = $request->session()->get(self::VERIFIED);

        if (! $v || ($v['at'] ?? 0) < now()->subMinutes(self::VERIFIED_MINUTES)->timestamp) {
            return null;
        }

        return StudentProfile::find($v['id']);
    }

    public function show(Request $request)
    {
        $settings = $this->form->settings();
        $session = $this->session();
        $profile = $this->verifiedProfile($request);

        return Inertia::render('PublicAdmission', [
            'settings' => array_intersect_key($settings, array_flip(['title', 'title_bn', 'intro', 'online_enabled', 'online_kinds'])),
            'fields' => $this->form->shown(),
            'session' => $session,
            // the same choices as the office form: session, medium, shift, then class and section
            'sessions' => $sessions = $this->openSessions(),
            'classes' => SchoolClass::whereIn('academic_year', $sessions)->where('status', 'active')->get()
                ->sort([SchoolClass::class, 'compare'])
                ->map(fn ($c) => ['id' => $c->id, 'label' => $c->full_label, 'session' => (string) $c->academic_year, 'shift_id' => $c->shift_id, 'medium_id' => $c->medium_id])->values(),
            'shifts' => \App\Models\Shift::active()->ordered()->get(['id', 'name']),
            'mediums' => \App\Models\Medium::active()->ordered()->get(['id', 'name']),
            'verified' => $profile ? ['name' => $profile->name_en, 'code' => $profile->code, 'values' => $this->form->valuesOf($profile, null)] : null,
            'done' => session('admission_done'),
        ]);
    }

    public function verify(Request $request)
    {
        $d = $request->validate(['code' => ['required', 'string', 'max:40'], 'mobile' => ['required', 'string', 'max:30']]);

        $profile = StudentProfile::where('code', trim($d['code']))
            ->where('guardian_mobile_norm', Normalize::mobile($d['mobile']))
            ->whereHas('enrollments')
            ->first();

        if (! $profile) {
            // the same answer whether the ID or the mobile was wrong: nothing to learn by guessing
            return back()->withErrors(['code' => __('student.form_not_found')]);
        }

        $request->session()->put(self::VERIFIED, ['id' => $profile->id, 'at' => now()->timestamp]);

        return back();
    }

    public function forget(Request $request)
    {
        $request->session()->forget(self::VERIFIED);

        return back();
    }

    public function store(Request $request, OnlineAdmissionService $applications)
    {
        // a hidden field only a program fills in: pretend it worked, store nothing
        if (filled($request->input('website'))) {
            return redirect()->route('admission.show')->with('admission_done', ['no' => 'RECEIVED', 'kind' => 'new']);
        }

        $settings = $this->form->settings();
        $kind = $request->validate(['kind' => ['required', Rule::in(AdmissionForm::KINDS)]])['kind'];

        if (! $settings['online_enabled'] || ! in_array($kind, $settings['online_kinds'], true)) {
            return back()->withErrors(['kind' => __('student.form_online_closed')]);
        }

        $session = $this->session();
        $profile = null;

        if ($kind !== 'new') {
            $profile = $this->verifiedProfile($request) ?? abort(back()->withErrors(['code' => __('student.form_verify_again')]));
        }

        $rules = $this->form->rules($kind);

        if ($kind !== 'update') {
            if (in_array((string) $request->input('academic_year'), $this->openSessions(), true)) {
                $session = (string) $request->input('academic_year');
            }

            // a class of that session, in the chosen medium and shift (a bare class name is still accepted)
            $chosen = array_filter(['shift_id' => $request->integer('shift_id'), 'medium_id' => $request->integer('medium_id')]);
            $rules['class_id'] = ['nullable', 'required_without:class_name', 'integer',
                Rule::exists('classes', 'id')->where(fn ($q) => $q->where($chosen + ['academic_year' => $session, 'status' => 'active']))];
            $rules['class_name'] = ['nullable', 'string', 'max:100', function ($attribute, $value, $fail) use ($session) {
                if (! SchoolClass::where('academic_year', $session)->where('class_name', $value)->where('status', 'active')->exists()) {
                    $fail(__('student.apply_choose_class'));
                }
            }];
            $rules['roll_number'] = ['nullable', 'string', 'max:50'];
        } else {
            $rules['change_reason'] = ['nullable', 'string', 'max:500'];
        }

        $d = $request->validate($rules, ['class_id.required_without' => __('student.apply_choose_class'), 'class_id.exists' => __('student.apply_choose_class')]);
        $classId = isset($d['class_id']) ? (int) $d['class_id'] : null;
        $data = $this->form->pick($d, $kind) + [
            'class_name' => $classId ? SchoolClass::whereKey($classId)->value('class_name') : ($d['class_name'] ?? null),
            'class_id' => $classId, 'roll_number' => $d['roll_number'] ?? null, 'change_reason' => $d['change_reason'] ?? null,
            'academic_year' => $session,
        ];

        if ($kind === 'readmit') {
            $data = array_filter($data, fn ($v) => $v !== null && $v !== '');        // unchanged details are not sent again
        }

        $application = $applications->submitForm($data, $kind, $profile?->id, $request->ip());
        $request->session()->forget(self::VERIFIED);

        return redirect()->route('admission.show')->with('admission_done', ['no' => $application->application_no, 'kind' => $kind]);
    }

    /** the blank form to print and fill in by hand */
    public function print(Request $request)
    {
        $kind = in_array($request->input('kind'), AdmissionForm::KINDS, true) ? $request->input('kind') : 'new';

        return AdmissionFormController::printView($request, $kind);
    }
}
