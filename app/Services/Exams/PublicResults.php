<?php

namespace App\Services\Exams;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What the website's result pages read. Thousands ask in the same minute, so everything here goes by an index, reads
 * what was stored when the result was processed, and works nothing out again.
 */
final class PublicResults
{
    /** wrong tries a minute for one student ID, and from one address (a mobile network puts thousands behind one) */
    private const TRIES = 15;

    private const TRIES_ADDRESS = 1200;

    public const TESTS_PER_PAGE = 15;

    private RateLimiter $misses;

    public function __construct()
    {
        $this->misses = new RateLimiter(Cache::store(config('cache.public_store')));
    }

    /** @return array{0:string,1:string} */
    private function keys(string $code, ?string $ip): array
    {
        return ['result-miss:' . sha1(mb_strtolower(trim($code))), 'result-miss-ip:' . $ip];
    }

    /** Only wrong tries are counted: a right one costs nothing, and birth dates still cannot be guessed one by one. */
    public function blocked(string $code, ?string $ip): bool
    {
        [$student, $address] = $this->keys($code, $ip);

        return $this->misses->tooManyAttempts($student, self::TRIES) || $this->misses->tooManyAttempts($address, self::TRIES_ADDRESS);
    }

    public function missed(string $code, ?string $ip): void
    {
        foreach ($this->keys($code, $ip) as $key) {
            $this->misses->hit($key, 60);
        }
    }

    /** the student's enrollments (one a year), newest first; empty unless both the ID and the birth date are right */
    public function enrollments(string $code, string $born): Collection
    {
        return DB::table('students as s')->leftJoin('student_profiles as p', 'p.id', '=', 's.profile_id')
            ->where('s.student_id', trim($code))->where('s.date_of_birth', $born)->whereNull('s.deleted_at')
            ->orderByDesc('s.academic_year')->orderByDesc('s.id')
            ->get(['s.id', 's.student_id as code', 's.student_name as name', 's.roll_number as roll', 'p.name_bn'])->keyBy('id');
    }

    private function published(Collection $students)
    {
        return DB::table('exam_results as r')
            ->join('exam_classes as ec', fn ($j) => $j->on('ec.exam_id', '=', 'r.exam_id')->on('ec.class_id', '=', 'r.class_id'))
            ->join('exams as e', 'e.id', '=', 'r.exam_id')
            ->whereNotNull('ec.published_at')->whereIn('r.student_id', $students->keys());
    }

    /** the years the student has a published result in, newest first */
    public function years(Collection $students): array
    {
        return $this->published($students)->distinct()->orderByDesc('e.academic_year')->pluck('e.academic_year')->map(fn ($y) => (string) $y)->all();
    }

    /** the published results of one exam or of one year, last exam first */
    public function results(Collection $students, ?int $exam, ?string $year = null): Collection
    {
        return $this->published($students)
            ->join('classes as c', 'c.id', '=', 'r.class_id')->leftJoin('study_groups as g', 'g.id', '=', 'c.study_group_id')
            ->when($exam, fn ($q) => $q->where('r.exam_id', $exam))
            ->when($year, fn ($q) => $q->where('e.academic_year', $year))
            ->orderByDesc('e.academic_year')->orderByDesc('e.sort_order')->orderByDesc('e.id')
            ->get(['r.*', 'e.name as exam', 'e.academic_year as year', 'c.class_name', 'c.class_title', 'c.section', 'c.section_title', 'g.name as group_name']);
    }

    private function publishedTests(Collection $students)
    {
        return DB::table('class_test_marks as m')->join('class_tests as t', 't.id', '=', 'm.class_test_id')
            ->join('classes as c', 'c.id', '=', 't.class_id')->join('subjects as s', 's.id', '=', 't.subject_id')
            ->whereIn('m.student_id', $students->keys())->whereNotNull('t.published_at');
    }

    /** the year and subject pairs of the student's published class tests */
    public function testChoices(Collection $students): Collection
    {
        return $this->publishedTests($students)->distinct()->orderByDesc('c.academic_year')->orderBy('s.name')
            ->get(['c.academic_year as year', 's.id as subject_id', 's.name as subject']);
    }

    /** the published class tests of a year, newest first; the position is that of ClassTests::ranking */
    public function tests(Collection $students, string $year, ?int $subject): LengthAwarePaginator
    {
        $page = $this->publishedTests($students)->where('c.academic_year', $year)
            ->when($subject, fn ($q) => $q->where('t.subject_id', $subject))
            ->orderByDesc('t.date')->orderByDesc('t.id')
            ->select(['t.id', 't.title', 't.date', 't.full_marks', 's.name as subject', 'm.marks', 'm.absent', 'm.student_id',
                'c.class_name', 'c.class_title', 'c.section', 'c.section_title'])
            ->paginate(self::TESTS_PER_PAGE);

        // the class's highest mark and how many did better, for the tests of this page only
        $class = DB::table('class_test_marks as m')
            ->join('class_test_marks as x', fn ($j) => $j->on('x.class_test_id', '=', 'm.class_test_id')->where('x.absent', false))
            ->join('students as xs', fn ($j) => $j->on('xs.id', '=', 'x.student_id')->whereNull('xs.deleted_at'))
            ->whereIn('m.class_test_id', array_column($page->items(), 'id'))->whereIn('m.student_id', $students->keys())
            ->groupBy('m.class_test_id')->selectRaw('m.class_test_id as id, MAX(x.marks) as highest, SUM(x.marks > m.marks) + 1 as position')->get()->keyBy('id');

        foreach ($page->items() as $test) {
            $test->highest = $class[$test->id]->highest ?? null;
            $test->position = $test->absent ? null : ($class[$test->id]->position ?? null);
        }

        return $page;
    }
}
