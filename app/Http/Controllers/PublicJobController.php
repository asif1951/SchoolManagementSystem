<?php

namespace App\Http\Controllers;

use App\Models\JobCircular;
use App\Models\WebsiteSetting;
use App\Services\Translator;
use App\Support\Lists;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Others → Job Circular on the website. Applications are sent by email, to the address of the circular or the school's. */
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
            ->select(['id', 'title', 'department', 'job_type', 'vacancy', 'salary', 'deadline']), 9);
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
                'interview', 'education', 'responsibilities', 'requirements', 'how_to_apply', 'file']) + $this->dates($job)
                + ['email' => $job->apply_email ?: WebsiteSetting::query()->value('email')],
        ]);
    }

    private function dates(JobCircular $job): array
    {
        return [
            'deadline' => $job->deadline->format('d M Y'),
            'days_left' => (int) Carbon::parse(now('Asia/Dhaka')->toDateString())->diffInDays(Carbon::parse($job->deadline->toDateString())),
        ];
    }
}
