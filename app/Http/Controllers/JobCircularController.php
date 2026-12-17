<?php

namespace App\Http\Controllers;

use App\Models\JobCircular;
use App\Support\Lists;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Website Management → Job Circular. People apply by email, so there is nothing to collect here. */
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
            'rows' => Lists::page(JobCircular::query()
                ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('department', 'like', $like)))
                ->when($f['type'] !== '', fn ($q) => $q->where('job_type', $f['type']))
                ->when($f['status'] === 'live', fn ($q) => $q->open())
                ->when($f['status'] === 'draft', fn ($q) => $q->where('published', false))
                ->when($f['status'] === 'expired', fn ($q) => $q->where('published', true)->where('deadline', '<', $today))
                ->orderByDesc('id'), 12),
            'types' => JobCircular::TYPES,
            'genders' => JobCircular::GENDERS,
            'today' => $today,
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
            'apply_email' => ['nullable', 'email', 'max:255'],
            'deadline' => ['required', 'date_format:Y-m-d'],
            'published' => ['required', 'boolean'],
            'remove_file' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:25600'],
        ], [
            'title.required' => 'Write the name of the post.', 'deadline.required' => 'Choose the last date to apply.', 'apply_email.email' => 'Write a correct email address.',
            'attachment.mimes' => 'The circular file must be a PDF or a picture.', 'attachment.max' => 'The circular file may be at most 25 MB.',
        ]);

        $had = $job->file;
        $file = $request->hasFile('attachment')
            ? Picture::store($request->file('attachment'), 'website/jobs')
            : (($d['remove_file'] ?? false) ? null : $had);

        unset($d['remove_file'], $d['attachment']);
        $job->fill($d);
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
        $job->delete();
        Picture::delete($job->file);

        return back()->with('success', 'The circular was deleted.');
    }
}
