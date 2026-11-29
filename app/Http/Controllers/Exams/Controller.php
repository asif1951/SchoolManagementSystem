<?php

namespace App\Http\Controllers\Exams;

use App\Http\Controllers\Controller as Base;
use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\Exams\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

abstract class Controller extends Base
{
    /** the user, who must hold one of these abilities in some scope */
    protected function need(Request $request, string ...$abilities): User
    {
        $user = $request->user();
        abort_unless($user && collect($abilities)->contains(fn ($a) => $user->canDo($a)), 403);

        return $user;
    }

    protected function years(): array
    {
        $years = SchoolClass::query()->distinct()->pluck('academic_year')->merge(Exam::query()->distinct()->pluck('academic_year'))
            ->map(fn ($y) => (string) $y)->unique()->sortDesc()->values()->all();

        return $years ?: [(string) now('Asia/Dhaka')->year];
    }

    public function label(object $c): string
    {
        $section = ($c->section_title ?? null) ?: $c->section;
        $group = $c->group_name ?? null;

        return trim((($c->class_title ?? null) ?: $c->class_name) . ($section ? " ({$section})" : '') . ($group ? " · {$group}" : ''));
    }

    /** the classes of an exam this user may use for the ability, in school order */
    protected function examClasses(User $user, Exam $exam, ?string $ability = null): Collection
    {
        $query = SchoolClass::query()->whereIn('id', DB::table('exam_classes')->where('exam_id', $exam->id)->pluck('class_id'));
        $scope = $ability && ! $user->canDo('exams.manage') && ! $user->canDo('exams.publish') ? $user->classScope($ability) : null;
        $scope === null || $query->whereIn('id', $scope);

        return $query->get()->sort(fn ($a, $b) => strnatcasecmp($a->class_name, $b->class_name) ?: strnatcasecmp((string) $a->section, (string) $b->section))->values();
    }

    protected function classOptions(Collection $classes): array
    {
        return $classes->map(fn ($c) => ['id' => $c->id, 'label' => $this->label($c)])->all();
    }

    /**
     * The choice every exam screen starts with: year → exam → class. A class asked for but not allowed is refused.
     *
     * @return array{exam:?Exam, class:?SchoolClass, props:array}
     */
    protected function picker(Request $request, User $user, ?string $ability = null): array
    {
        $years = $this->years();
        $asked = $request->filled('exam') ? Exam::findOrFail((int) $request->input('exam')) : null;
        $year = $asked?->academic_year ?? (in_array((string) $request->input('year'), $years, true) ? (string) $request->input('year') : $years[0]);
        $exams = Exam::forYear($year)->ordered()->get();
        $exam = $asked ?? $exams->last();
        $classes = $exam ? $this->examClasses($user, $exam, $ability) : collect();
        $class = null;

        if ($request->filled('class') && $exam) {
            $class = $classes->firstWhere('id', (int) $request->input('class'));
            abort_unless($class, 403);
        }

        return ['exam' => $exam, 'class' => $class, 'props' => [
            'years' => $years, 'year' => $year,
            'exams' => $exams->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'status' => $e->status])->all(), 'examId' => $exam?->id,
            'classes' => $this->classOptions($classes), 'classId' => $class?->id,
        ]];
    }

    /** an exam and one of its classes from a request that changes or prints something */
    protected function pair(Request $request, User $user, ?string $ability = null): array
    {
        $exam = Exam::findOrFail((int) $request->input('exam'));
        $class = $this->examClasses($user, $exam, $ability)->firstWhere('id', (int) $request->input('class'));
        abort_unless($class, 403);

        return [$exam, $class];
    }

    protected function compiles(User $user, SchoolClass $class): void
    {
        abort_unless(Access::compile($user, $class), 403);
    }
}
