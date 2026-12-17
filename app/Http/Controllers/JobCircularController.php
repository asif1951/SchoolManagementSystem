<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Models\JobCircular;
use App\Support\Lists;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Website Management → Job Circular: the circulars, and the applications that came in for them. */
class JobCircularController extends Controller
{
    public function index(Request $request)
    {
        $f = [
            'search' => trim(mb_substr((string) $request->input('search', ''), 0, 100)),
            'type' => in_array($request->input('type'), JobCircular::TYPES, true) ? $request->input('type') : '',
            'status' => in_array($request->input('status'), ['live', 'draft', 'expired'], true) ? $request->input('status') : '',
        ];
        $like = '%' . addcslashes($f['search'], '%_\\') . '%';
        $today = now('Asia/Dhaka')->toDateString();

        return Inertia::render('WebsiteManagement/JobCirculars', [
            'filters' => $f,
            'rows' => Lists::page(JobCircular::query()->withCount('applications')
                ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('department', 'like', $like)))
                ->when($f['type'] !== '', fn ($q) => $q->where('job_type', $f['type']))
                ->when($f['status'] === 'live', fn ($q) => $q->open())
                ->when($f['status'] === 'draft', fn ($q) => $q->where('published', false))
                ->when($f['status'] === 'expired', fn ($q) => $q->where('published', true)->where('deadline', '<', $today))
                ->orderByDesc('id'), 12),
            'types' => JobCircular::TYPES,
            'genders' => JobCircular::GENDERS,
            'today' => $today,
            'newApplications' => JobApplication::where('status', 'new')->count(),
        ]);
    }

    private function save(Request $request, JobCircular $job): void
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'job_type' => ['required', Rule::in(JobCircular::TYPES)],
            'vacancy' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'gender' => ['required', Rule::in(JobCircular::GENDERS)],
            'age_limit' => ['nullable', 'string', 'max:100'],
            'experience' => ['nullable', 'string', 'max:255'],
            'salary' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'fee' => ['nullable', 'string', 'max:100'],
            'interview' => ['nullable', 'string', 'max:255'],
            'education' => ['nullable', 'string', 'max:5000'],
            'responsibilities' => ['nullable', 'string', 'max:5000'],
            'requirements' => ['nullable', 'string', 'max:5000'],
            'how_to_apply' => ['nullable', 'string', 'max:5000'],
            'deadline' => ['required', 'date_format:Y-m-d'],
            'online_apply' => ['required', 'boolean'],
            'published' => ['required', 'boolean'],
            'remove_file' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:25600'],
        ], ['title.required' => 'Write the name of the post.', 'deadline.required' => 'Choose the last date to apply.', 'attachment.mimes' => 'The circular file must be a PDF or a picture.', 'attachment.max' => 'The circular file may be at most 25 MB.']);

        $had = $job->file;
        $file = $request->hasFile('attachment')
            ? Picture::store($request->file('attachment'), 'website/jobs')
            : (($d['remove_file'] ?? false) ? null : $had);

        unset($d['remove_file'], $d['attachment']);
        $job->fill($d + ['file' => $file]);
        $job->file = $file;
        $job->save();

        if ($had && $had !== $file) {
            Picture::delete($had);
        }
    }

    public function store(Request $request)
    {
        $this->save($request, new JobCircular(['created_by' => $request->user()->id]));

        return back()->with('success', 'The circular was added.');
    }

    public function update(Request $request, int $job)
    {
        $this->save($request, JobCircular::findOrFail($job));

        return back()->with('success', 'The circular was saved.');
    }

    public function destroy(int $job)
    {
        $job = JobCircular::findOrFail($job);

        if ($job->applications()->exists()) {
            return back()->with('error', 'People have applied for this job. Delete its applications first, or unpublish the circular.');
        }

        $job->delete();
        Picture::delete($job->file);

        return back()->with('success', 'The circular was deleted.');
    }

    public function applications(Request $request)
    {
        $f = [
            'search' => trim(mb_substr((string) $request->input('search', ''), 0, 100)),
            'job' => ctype_digit((string) $request->input('job')) ? (string) $request->input('job') : '',
            'status' => in_array($request->input('status'), JobApplication::STATUSES, true) ? $request->input('status') : '',
        ];
        $like = '%' . addcslashes($f['search'], '%_\\') . '%';

        $page = Lists::page(JobApplication::query()->with('circular:id,title')
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like)->orWhere('application_no', 'like', $like)))
            ->when($f['job'] !== '', fn ($q) => $q->where('job_circular_id', $f['job']))
            ->when($f['status'] !== '', fn ($q) => $q->where('status', $f['status']))
            ->orderByDesc('id'), 15);
        $page->through(fn (JobApplication $a) => [
            'id' => $a->id, 'no' => $a->application_no, 'job' => $a->circular?->title,
            'name' => $a->name, 'phone' => $a->phone, 'email' => $a->email, 'address' => $a->address,
            'education' => $a->education, 'experience' => $a->experience, 'message' => $a->message,
            'status' => $a->status, 'note' => $a->note, 'has_photo' => (bool) $a->photo,
            'date' => $a->created_at->timezone('Asia/Dhaka')->format('d M Y, h:i A'),
        ]);

        return Inertia::render('WebsiteManagement/JobApplications', [
            'filters' => $f,
            'rows' => $page,
            'statuses' => JobApplication::STATUSES,
            'jobs' => JobCircular::query()->has('applications')->orderByDesc('id')->get(['id', 'title']),
        ]);
    }

    public function review(Request $request, int $application)
    {
        $d = $request->validate(['status' => ['required', Rule::in(JobApplication::STATUSES)], 'note' => ['nullable', 'string', 'max:3000']]);
        JobApplication::findOrFail($application)->update($d);

        return back()->with('success', 'The application was saved.');
    }

    public function file(int $application, string $kind)
    {
        $a = JobApplication::findOrFail($application);
        $path = $kind === 'photo' ? $a->photo : $a->cv;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        return $kind === 'photo'
            ? Storage::disk('local')->response($path, null, $headers)
            : Storage::disk('local')->download($path, $a->application_no . '-cv.' . pathinfo($path, PATHINFO_EXTENSION), $headers);
    }

    public function destroyApplication(int $application)
    {
        $a = JobApplication::findOrFail($application);
        $a->delete();
        Storage::disk('local')->delete(array_filter([$a->cv, $a->photo]));

        return back()->with('success', 'The application was deleted.');
    }
}
