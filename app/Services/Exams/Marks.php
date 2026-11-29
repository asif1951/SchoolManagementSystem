<?php

namespace App\Services\Exams;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Entering marks. A save is one transaction: every value is checked against the paper, the student must sit the
 * subject, a locked or published sheet refuses changes, and a screen showing an older revision cannot overwrite newer
 * marks.
 */
class Marks
{
    public function __construct(private Papers $papers)
    {
    }

    /** why this user may not change marks of this exam and class at all, or null */
    public function closed(User $user, Exam $exam, SchoolClass $class): ?string
    {
        $link = DB::table('exam_classes')->where('exam_id', $exam->id)->where('class_id', $class->id)->first();

        return match (true) {
            ! $link => 'This class does not sit this exam. Add it under Create Exam and Config.',
            (bool) $link->published_at => 'The result of this class is published. Unpublish it before changing marks.',
            $exam->status === 'draft' => 'Mark entry is not open: the exam is still a draft.',
            $exam->status === 'closed' && ! $user->canDo('exams.manage') => 'Mark entry for this exam is closed.',
            default => null,
        };
    }

    /**
     * The sheet of one class: the chosen subjects (all the user may see), their students and what is entered.
     *
     * @param  array<int,int>|null  $only  subject ids
     */
    public function sheet(User $user, Exam $exam, SchoolClass $class, ?array $only = null): array
    {
        $allowed = Access::subjects($user, $class, 'results.view');
        $subjects = array_values(array_filter($this->papers->subjects($exam, $class),
            fn ($s) => ($allowed === null || in_array($s['id'], $allowed, true)) && ($only === null || in_array($s['id'], $only, true))));
        $students = $this->papers->students($exam, $class);
        $takers = $this->papers->takers($class, $subjects, $students);
        $ids = array_column($subjects, 'id');

        $marks = [];

        foreach (DB::table('exam_marks')->where('exam_id', $exam->id)->where('class_id', $class->id)->whereIn('subject_id', $ids)->get(['student_id', 'subject_id', 'component_type_id', 'marks']) as $m) {
            $marks[$m->subject_id][$m->student_id][$m->component_type_id] = (float) $m->marks;
        }

        $absent = [];

        foreach (DB::table('exam_attendance')->where('exam_id', $exam->id)->where('class_id', $class->id)->whereIn('subject_id', $ids)->where('present', false)->get(['student_id', 'subject_id']) as $a) {
            $absent[$a->subject_id][$a->student_id] = true;
        }

        $sheets = DB::table('exam_sheets as s')->leftJoin('users as u', 'u.id', '=', 's.locked_by')->where('s.exam_id', $exam->id)->where('s.class_id', $class->id)->get(['s.subject_id', 's.revision', 's.locked_at', 'u.name'])->keyBy('subject_id');
        $closed = $this->closed($user, $exam, $class);

        return [
            'closed' => $closed,
            'subjects' => array_map(function ($s) use ($user, $class, $sheets, $takers, $closed) {
                $sheet = $sheets[$s['id']] ?? null;
                $mine = Access::subject($user, $class, $s['id'], 'results.enter');

                return $s + [
                    'revision' => (int) ($sheet->revision ?? 0), 'locked' => (bool) ($sheet->locked_at ?? false), 'locked_by' => $sheet->name ?? null,
                    'takers' => array_keys($takers[$s['id']]), 'editable' => ! $closed && $mine && ! ($sheet->locked_at ?? false),
                    'can_lock' => ! $closed && Access::subject($user, $class, $s['id'], 'results.lock'), 'can_unlock' => $user->canDo('results.unlock', $class),
                ];
            }, $subjects),
            'students' => $students->map(fn ($s) => ['id' => $s->id, 'roll' => $s->roll_number, 'name' => $s->student_name, 'code' => $s->student_id])->all(),
            'marks' => (object) $marks,
            'absent' => (object) $absent,
        ];
    }

    /**
     * @param  array<int,array{revision:int,rows:array<int,array{student_id:int,absent?:bool,marks?:array}>}>  $subjectRows  subject id => its changed rows
     * @return int rows saved
     */
    public function save(User $user, Exam $exam, SchoolClass $class, array $subjectRows): int
    {
        if ($why = $this->closed($user, $exam, $class)) {
            $this->fail($why);
        }

        $subjects = collect($this->papers->subjects($exam, $class))->keyBy('id');
        $students = $this->papers->students($exam, $class);
        $takers = $this->papers->takers($class, $subjects->values()->all(), $students);
        $names = $students->pluck('student_name', 'id');

        return DB::transaction(function () use ($user, $exam, $class, $subjectRows, $subjects, $takers, $names) {
            $saved = 0;
            $now = now();

            // one saver at a time per class, so revisions and locks are read truthfully
            SchoolClass::whereKey($class->id)->lockForUpdate()->first();

            if ($why = $this->closed($user, $exam, $class)) {
                $this->fail($why);
            }

            foreach ($subjectRows as $subjectId => $input) {
                $subject = $subjects[$subjectId] ?? null;

                if (! $subject || ! Access::subject($user, $class, (int) $subjectId, 'results.enter')) {
                    $this->fail('You may not enter marks for one of these subjects.');
                }

                $sheet = $this->sheetRow($exam->id, $class->id, (int) $subjectId);

                if ($sheet->locked_at) {
                    $this->fail("{$subject['name']} is locked.");
                }

                if ((int) $sheet->revision !== (int) $input['revision']) {
                    $this->fail("{$subject['name']} was changed by someone else meanwhile. Reload the page and enter your changes again.");
                }

                $parts = collect($subject['parts'])->keyBy('component');
                $upsert = [];
                $attendance = [];
                $changes = 0;

                foreach ($input['rows'] as $row) {
                    $student = (int) $row['student_id'];

                    if (! isset($takers[$subjectId][$student])) {
                        $this->fail("A student on the sheet does not take {$subject['name']}.");
                    }

                    $absent = ! empty($row['absent']);
                    $key = ['exam_id' => $exam->id, 'student_id' => $student, 'subject_id' => (int) $subjectId];
                    $any = false;

                    foreach ($row['marks'] ?? [] as $component => $value) {
                        $part = $parts[(int) $component] ?? $this->fail("{$subject['name']} has no such mark part.");
                        $value = $value === null || $value === '' ? null : $value;

                        if ($value !== null && (! is_numeric($value) || $value < 0 || $value > $part['full'])) {
                            $this->fail("{$names[$student]}: {$subject['name']} {$part['code']} must be between 0 and " . (float) $part['full'] . '.');
                        }

                        if ($absent || $value === null) {
                            DB::table('exam_marks')->where($key + ['component_type_id' => (int) $component])->delete();
                        } else {
                            $any = true;
                            $upsert[] = $key + ['class_id' => $class->id, 'component_type_id' => (int) $component, 'marks' => round((float) $value, 2),
                                'entered_by' => $user->id, 'updated_by' => $user->id, 'created_at' => $now, 'updated_at' => $now];
                        }
                    }

                    if ($absent) {
                        DB::table('exam_marks')->where($key)->delete();
                    }

                    if ($absent || $any) {
                        $attendance[] = $key + ['class_id' => $class->id, 'present' => ! $absent, 'recorded_by' => $user->id, 'created_at' => $now, 'updated_at' => $now];
                    } elseif (array_key_exists('absent', $row)) {
                        // nothing entered and not absent any more: back to "not recorded"
                        DB::table('exam_attendance')->where($key)->delete();
                    }

                    $changes++;
                }

                foreach (array_chunk($upsert, 500) as $chunk) {
                    DB::table('exam_marks')->upsert($chunk, ['exam_id', 'student_id', 'subject_id', 'component_type_id'], ['marks', 'updated_by', 'updated_at']);
                }

                if ($attendance) {
                    DB::table('exam_attendance')->upsert($attendance, ['exam_id', 'student_id', 'subject_id'], ['present', 'recorded_by', 'updated_at']);
                }

                if ($changes) {
                    DB::table('exam_sheets')->where('id', $sheet->id)->update(['revision' => $sheet->revision + 1, 'updated_at' => $now]);
                    AuditLog::record($exam, 'exam.marks', ['class_id' => $class->id, 'subject' => $subject['name'], 'students' => $changes], $user->id);
                    $saved += $changes;
                }
            }

            if ($saved) {
                DB::table('exam_classes')->where('exam_id', $exam->id)->where('class_id', $class->id)->whereNotNull('processed_at')->update(['stale' => true]);
            }

            return $saved;
        });
    }

    public function lock(User $user, Exam $exam, SchoolClass $class, int $subjectId, bool $lock): void
    {
        $ok = $lock ? Access::subject($user, $class, $subjectId, 'results.lock') : $user->canDo('results.unlock', $class);
        abort_unless($ok, 403);

        DB::transaction(function () use ($user, $exam, $class, $subjectId, $lock) {
            SchoolClass::whereKey($class->id)->lockForUpdate()->first();

            if ($why = $this->closed($user, $exam, $class)) {
                $this->fail($why);
            }

            abort_unless(collect($class->subjectPlan())->contains('subject_id', $subjectId), 404);
            $sheet = $this->sheetRow($exam->id, $class->id, $subjectId);
            DB::table('exam_sheets')->where('id', $sheet->id)->update(['locked_at' => $lock ? now() : null, 'locked_by' => $lock ? $user->id : null, 'revision' => $sheet->revision + 1, 'updated_at' => now()]);
            AuditLog::record($exam, $lock ? 'exam.locked' : 'exam.unlocked', ['class_id' => $class->id, 'subject_id' => $subjectId], $user->id);
        });
    }

    private function sheetRow(int $examId, int $classId, int $subjectId): object
    {
        $key = ['exam_id' => $examId, 'class_id' => $classId, 'subject_id' => $subjectId];
        DB::table('exam_sheets')->insertOrIgnore($key + ['revision' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('exam_sheets')->where($key)->lockForUpdate()->first();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['marks' => $message]);
    }
}
