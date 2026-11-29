<?php

namespace App\Services\Exams;

use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who may do what with marks, on top of the roles: `results.*:own` means the classes a person is class teacher of
 * (every subject) or teaches in (only those subjects).
 */
class Access
{
    /** @return array<int,int>|null subject ids of this class the user may use for the ability: null = all */
    public static function subjects(User $user, SchoolClass $class, string $ability): ?array
    {
        $names = $user->subjectsAllowedFor($class, $ability);

        return $names === null ? null : ($names ? DB::table('subjects')->whereIn('name', $names)->pluck('id')->map(fn ($i) => (int) $i)->all() : []);
    }

    public static function subject(User $user, SchoolClass $class, int $subjectId, string $ability): bool
    {
        $ids = self::subjects($user, $class, $ability);

        return $ids === null || in_array($subjectId, $ids, true);
    }

    /** may see the complete result of the class: every subject, totals and positions */
    public static function compile(User $user, SchoolClass $class): bool
    {
        return $user->canDo('results.compile', $class) || $user->canDo('exams.manage') || $user->canDo('exams.publish');
    }
}
