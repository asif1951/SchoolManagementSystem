<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Models\JobCircular;
use App\Services\Translator;
use App\Support\Lists;
use App\Support\Normalize;
use App\Support\Picture;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

/**
 * Others → Job Circular on the website, with the online application form (no login). The form is protected by a rate
 * limit, a hidden honeypot field and strict validation. A CV and a photo go to the private disk only.
 */
class PublicJobController extends Controller
{
    public function index(Request $request)
    {
        $f = [
            'search' => trim(mb_substr((string) $request->input('search', ''), 0, 100)),
            'type' => in_array($request->input('type'), JobCircular::TYPES, true) ? $request->input('type') : '',
        ];
        $like = '%' . addcslashes($f['search'], '%_\\') . '%';
        $also = Translator::sourcesLike($f['search']);

        $page = Lists::page(JobCircular::open()
            ->when($f['type'] !== '', fn ($q) => $q->where('job_type', $f['type']))
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('department', 'like', $like)->orWhereIn('title', $also)))
            ->orderBy('deadline')->orderByDesc('id')
            ->select(['id', 'title', 'department', 'job_type', 'vacancy', 'salary', 'deadline', 'online_apply']), 9);
        $page->through(fn (JobCircular $job) => $this->dates($job) + $job->toArray());

        return Inertia::render('PublicJobs', [
            'filters' => $f,
            'rows' => $page,
            'types' => (object) JobCircular::open()->selectRaw('job_type, COUNT(*) total')->groupBy('job_type')->pluck('total', 'job_type')->all(),
        ]);
    }

    public function show(int $job)
    {
        $job = JobCircular::open()->findOrFail($job);

        return Inertia::render('PublicJob', [
            'job' => $job->only(['id', 'title', 'department', 'job_type', 'vacancy', 'gender', 'age_limit', 'experience', 'salary', 'location', 'fee',
                'interview', 'education', 'responsibilities', 'requirements', 'how_to_apply', 'file', 'online_apply']) + $this->dates($job),
            'done' => session('job_applied'),
        ]);
    }

    public function apply(Request $request, int $job)
    {
        $job = JobCircular::open()->where('online_apply', true)->findOrFail($job);

        // a hidden field only a program fills in: pretend it worked, store nothing
        if (filled($request->input('website'))) {
            return redirect()->route('jobs.show', $job->id)->with('job_applied', ['no' => 'JA-RECEIVED']);
        }

        $d = $request->validate([
            'name'       => ['required', 'string', 'max:255'],
            'phone'      => ['required', 'string', 'max:30', function ($attribute, $value, $fail) {
                if (! preg_match('/^1[3-9]\d{8}$/', (string) Normalize::mobile($value))) {
                    $fail('Enter a valid mobile number (01XXXXXXXXX).');
                }
            }],
            'email'      => ['nullable', 'email', 'max:255'],
            'address'    => ['nullable', 'string', 'max:500'],
            'education'  => ['required', 'string', 'max:500'],
            'experience' => ['nullable', 'string', 'max:500'],
            'message'    => ['nullable', 'string', 'max:3000'],
            'cv'         => ['required', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:5120'],
            'photo'      => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360'],
        ], [
            'name.required' => 'Write your name.', 'phone.required' => 'Write your mobile number.', 'education.required' => 'Write your education.',
            'email.email' => 'Enter a valid email address.',
            'cv.required' => 'Attach your CV.', 'cv.mimes' => 'The CV must be a PDF, Word file or picture.', 'cv.max' => 'The CV may be at most 5 MB.',
            'photo.image' => 'The photo must be a picture.', 'photo.max' => 'The photo may be at most 15 MB.',
        ]);

        $cv = $request->file('cv')->store('job-applications', 'local');
        $photo = null;

        try {
            $photo = $request->hasFile('photo') ? Picture::store($request->file('photo'), 'job-applications', 900, 'local') : null;

            $application = JobApplication::create(array_merge($d, [
                'job_circular_id' => $job->id, 'cv' => $cv, 'photo' => $photo, 'ip' => $request->ip(),
                'application_no' => 'JA-' . now('Asia/Dhaka')->format('y') . '-' . strtoupper(Str::random(8)),
            ]));
        } catch (Throwable $e) {
            Storage::disk('local')->delete(array_filter([$cv, $photo]));

            throw $e;
        }

        return redirect()->route('jobs.show', $job->id)->with('job_applied', ['no' => $application->application_no]);
    }

    private function dates(JobCircular $job): array
    {
        return [
            'deadline' => $job->deadline->format('d M Y'),
            'days_left' => (int) Carbon::parse(now('Asia/Dhaka')->toDateString())->diffInDays(Carbon::parse($job->deadline->toDateString())),
        ];
    }
}
