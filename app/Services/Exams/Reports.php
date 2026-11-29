<?php

namespace App\Services\Exams;

use App\Models\Exam;
use Illuminate\Support\Collection;

/** The table reports of an exam. (The tabulation sheet and marksheets have their own print layouts.) */
class Reports
{
    /** type => [title, needs one class] */
    public const TYPES = [
        'tabulation' => ['Tabulation sheet', true],
        'marksheets' => ['Marksheets of a class', true],
        'merit' => ['Merit list', false],
        'summary' => ['Pass and fail summary', false],
        'subjects' => ['Subject-wise analysis', false],
        'grades' => ['Grade distribution', false],
        'failed' => ['Failed students', false],
        'absent' => ['Absentees by subject', false],
    ];

    public function __construct(private Results $results)
    {
    }

    /** @return array{title:string, columns:array<int,string>, rows:array<int,array>, left:array<int,int>} */
    public function table(string $type, Exam $exam, Collection $classes, \Closure $label): array
    {
        $columns = [];
        $rows = [];
        $left = [0];
        $grades = [];

        foreach ($classes as $class) {
            $r = $this->results->compute($exam, $class);
            $name = $label($class);

            switch ($type) {
                case 'merit':
                    $columns = ['Class', 'Position', 'Roll', 'Name', 'Total', 'GPA', 'Grade'];
                    $left = [0, 3];

                    foreach (collect($r['rows'])->where('status', 'Passed')->sortBy('position') as $s) {
                        $rows[] = [$name, $s['position'], $s['roll'], $s['name'], $s['total'], number_format($s['gpa'], 2), $s['grade']];
                    }
                    break;

                case 'summary':
                    $columns = ['Class', 'Students', 'Appeared', 'Passed', 'Failed', 'Incomplete', 'Pass %'];
                    $x = $r['summary'];
                    $rows[] = [$name, $x['students'], $x['appeared'], $x['passed'], $x['failed'], $x['incomplete'], $x['pass_rate'] ?? '—'];
                    break;

                case 'subjects':
                    $columns = ['Class', 'Subject', 'Students', 'Entered', 'Absent', 'Passed', 'Failed', 'Highest', 'Average'];
                    $left = [0, 1];

                    foreach ($r['subjects'] as $subject) {
                        $cells = collect($r['rows'])->map(fn ($s) => $s['cells'][$subject['id']] ?? null)->filter();
                        $entered = $cells->whereNotNull('mark');
                        $sat = $entered->where('absent', false);
                        $rows[] = [$name, $subject['name'], $cells->count(), $entered->count(), $entered->where('absent', true)->count(), $entered->where('fail', false)->count(),
                            $entered->where('fail', true)->count(), $sat->max('mark') ?? '—', $sat->isEmpty() ? '—' : round($sat->avg('mark'), 2)];
                    }
                    break;

                case 'grades':
                    $grades = array_column($r['grading'], 'grade');
                    $columns = ['Class', ...$grades];
                    $rows[] = [$name, ...array_map(fn ($g) => collect($r['rows'])->where('grade', $g)->count(), $grades)];
                    break;

                case 'failed':
                    $columns = ['Class', 'Roll', 'Name', 'Failed subjects', 'Which'];
                    $left = [0, 2, 4];

                    foreach (collect($r['rows'])->where('status', 'Failed') as $s) {
                        $rows[] = [$name, $s['roll'], $s['name'], $s['failed'], collect($s['cells'])->where('fail', true)->pluck('subject')->implode(', ')];
                    }
                    break;

                case 'absent':
                    $columns = ['Class', 'Roll', 'Name', 'Absent in'];
                    $left = [0, 2, 3];

                    foreach ($r['rows'] as $s) {
                        $away = collect($s['cells'])->where('absent', true)->pluck('subject');
                        $away->isNotEmpty() && $rows[] = [$name, $s['roll'], $s['name'], $away->implode(', ')];
                    }
                    break;
            }
        }

        return ['title' => self::TYPES[$type][0], 'columns' => $columns, 'rows' => $rows, 'left' => $left];
    }
}
