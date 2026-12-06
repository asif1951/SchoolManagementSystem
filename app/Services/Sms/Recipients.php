<?php

namespace App\Services\Sms;

use App\Models\Hr\Employee;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * Who a message goes to. Students are found by session / class / section / group (or picked one by one),
 * their number is the guardian's, father's or mother's as chosen. Bad numbers and repeats are told, never silently sent.
 */
final class Recipients
{
    public const AUDIENCES = ['students' => 'Students (guardians)', 'teachers' => 'Teachers', 'staff' => 'Staff', 'custom' => 'Typed numbers'];
    public const TO = ['guardian' => 'Guardian (else father, else mother)', 'father' => 'Father', 'mother' => 'Mother', 'both' => 'Father and mother'];
    public const LIMIT = 20000;

    /**
     * @param array $spec audience, year, class_name, class_id, group_id, student_ids[], to, numbers
     * @return array{rows: Collection, invalid: array, duplicates: int, total: int}
     */
    public function resolve(array $spec): array
    {
        $raw = match ($spec['audience'] ?? 'students') {
            'teachers' => $this->employees('teacher'),
            'staff'    => $this->employees('staff'),
            'custom'   => $this->typed((string) ($spec['numbers'] ?? '')),
            default    => $this->students($spec),
        };

        $rows = collect();
        $invalid = [];
        $seen = [];
        $duplicates = 0;

        foreach ($raw as $r) {
            $phone = Text::phone($r['phone'] ?? null);
            if (! $phone) {
                $invalid[] = ['name' => $r['name'], 'phone' => (string) ($r['phone'] ?? ''), 'why' => blank($r['phone'] ?? null) ? 'no number' : 'not a mobile number'];

                continue;
            }
            if (isset($seen[$phone])) {
                $duplicates++;

                continue;
            }
            $seen[$phone] = true;
            $rows->push(array_merge($r, ['phone' => $phone]));
        }

        return ['rows' => $rows, 'invalid' => $invalid, 'duplicates' => $duplicates, 'total' => count($raw)];
    }

    /** a student's number(s) by the chosen way; an enrollment row for the filling of the message goes with it */
    public static function phonesOf(Student $s, string $to): array
    {
        return match ($to) {
            'father'   => [$s->father_phone],
            'mother'   => [$s->mother_phone],
            'both'     => [$s->father_phone, $s->mother_phone],
            default    => [$s->guardian_phone ?: ($s->father_phone ?: $s->mother_phone)],
        };
    }

    private function students(array $spec): array
    {
        // "pick students" with nobody picked is nobody, never everybody
        if (($spec['scope'] ?? 'all') === 'one' && empty($spec['student_ids'])) {
            return [];
        }

        $q = Student::query()->where('status', 'active')->with('schoolClass')
            ->when(! empty($spec['student_ids']), fn ($q) => $q->whereIn('id', array_slice((array) $spec['student_ids'], 0, self::LIMIT)))
            ->when(empty($spec['student_ids']) && ($spec['scope'] ?? 'all') !== 'one', function ($q) use ($spec) {
                $q->when(! empty($spec['year']), fn ($w) => $w->where('academic_year', $spec['year']))
                    ->when(! empty($spec['class_id']), fn ($w) => $w->where('class_id', $spec['class_id']))
                    ->when(empty($spec['class_id']) && ! empty($spec['class_name']), fn ($w) => $w->whereIn('class_id', \App\Models\SchoolClass::where('class_name', $spec['class_name'])->when(! empty($spec['year']), fn ($c) => $c->where('academic_year', $spec['year']))->select('id')))
                    ->when(! empty($spec['group_id']), fn ($w) => $w->where(fn ($x) => $x->where('study_group_id', $spec['group_id'])->orWhereIn('class_id', \App\Models\SchoolClass::where('study_group_id', $spec['group_id'])->select('id'))));
            })
            ->orderBy('class_id')->orderBy('roll_number')->orderBy('student_name')->limit(self::LIMIT);

        $to = array_key_exists($spec['to'] ?? '', self::TO) ? $spec['to'] : 'guardian';
        $out = [];

        foreach ($q->get() as $s) {
            foreach (self::phonesOf($s, $to) as $i => $phone) {
                $out[] = ['type' => 'student', 'id' => $s->id, 'name' => $s->student_name, 'phone' => $phone, 'student' => $s, 'sub' => trim(($s->schoolClass?->full_label ?? '') . ' · ' . $s->student_id)];
                if ($to === 'both' && $i === 0 && ! $phone) {
                    continue;
                }
            }
        }

        return $out;
    }

    private function employees(string $kind): array
    {
        return Employee::query()->where('kind', $kind)->where('status', 'active')->orderBy('name_en')->limit(self::LIMIT)->get()
            ->map(fn ($e) => ['type' => $kind, 'id' => $e->id, 'name' => $e->name_en, 'phone' => $e->phone, 'student' => null, 'sub' => $kind])->all();
    }

    private function typed(string $text): array
    {
        return collect(preg_split('/[\s,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY))->take(self::LIMIT)
            ->map(fn ($n) => ['type' => 'custom', 'id' => null, 'name' => $n, 'phone' => $n, 'student' => null, 'sub' => 'typed'])->all();
    }
}
