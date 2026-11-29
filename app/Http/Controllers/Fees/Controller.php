<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Accounts\Controller as Base;
use App\Models\Student;
use App\Models\User;
use App\Services\Fees\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

abstract class Controller extends Base
{
    protected function can(Request $request): array
    {
        $u = $request->user();

        return ['collect' => $u->canDo('fees.collect'), 'setup' => $u->canDo('fees.manage_structures'), 'discount' => $u->canDo('fees.discount'),
            'reverse' => $u->canDo('fees.reverse'), 'approve' => $u->canDo('fees.approve'), 'reports' => $u->canDo('fees.reports')];
    }

    /** students found by ID, name or roll, optionally within a class; newest session first */
    protected function search(string $q, ?int $classId = null): array
    {
        $q = trim($q);

        if ($q === '' && ! $classId) {
            return [];
        }

        $like = '%' . addcslashes($q, '%_\\') . '%';

        return Student::query()->with('schoolClass:id,class_name,section')
            ->when($classId, fn ($w) => $w->where('class_id', $classId))
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('student_id', 'like', $like)->orWhere('student_name', 'like', $like)
                ->when(ctype_digit($q), fn ($r) => $r->orWhere('roll_number', (int) $q))))
            ->orderByDesc('academic_year')->orderByRaw($classId ? 'CAST(roll_number AS UNSIGNED)' : 'student_name')->limit($classId ? 150 : 25)
            ->get(['id', 'student_id', 'student_name', 'roll_number', 'class_id', 'academic_year', 'status'])
            ->map(fn (Student $s) => $this->brief($s))->all();
    }

    protected function brief(Student $s): array
    {
        return ['id' => $s->id, 'code' => $s->student_id, 'name' => $s->student_name, 'roll' => $s->roll_number, 'session' => (string) $s->academic_year,
            'class' => trim(($s->schoolClass?->class_name ?? '') . ' ' . ($s->schoolClass?->section ?? '')), 'status' => $s->status];
    }

    protected function classes(): array
    {
        return DB::table('classes as c')->leftJoin('study_groups as g', 'g.id', '=', 'c.study_group_id')->leftJoin('shifts as s', 's.id', '=', 'c.shift_id')
            ->orderByDesc('c.academic_year')->orderByRaw('LENGTH(c.class_name), c.class_name')->orderBy('c.section')->orderBy('g.sort_order')
            ->get(['c.id', 'c.class_name', 'c.section', 'c.academic_year', 'g.name as group', 's.name as shift'])
            // group and shift tell apart classes with the same name and section
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->class_name, 'section' => (string) $c->section, 'session' => (string) $c->academic_year,
                'label' => implode(' · ', array_filter([trim("{$c->class_name} {$c->section}"), $c->group, $c->shift])),
                'part' => implode(' · ', array_filter([$c->section, $c->group, $c->shift])) ?: 'Whole class'])->all();
    }

    protected function taka(int $paisa): string
    {
        return Money::taka($paisa);
    }
}
