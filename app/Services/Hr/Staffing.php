<?php

namespace App\Services\Hr;

use App\Models\AuditLog;
use App\Models\ClassSubjectTeacher;
use App\Models\ClassTeacherAssignment;
use App\Models\Hr\Employee;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** What joins HR to the rest of the school: a person's login, the work they hold, and handing it over when they leave. */
class Staffing
{
    /** @return array{class_teacher:array<int,string>, subjects:array<int,string>, periods:int} what the person holds now */
    public function workload(Employee $e): array
    {
        $own = ClassTeacherAssignment::query()->current()->where('teacher_id', $e->id)->pluck('class_id');
        $subjects = ClassSubjectTeacher::query()->current()->where('teacher_id', $e->id)->orderBy('class_id')->get();
        $classes = SchoolClass::whereIn('id', $own->merge($subjects->pluck('class_id'))->unique())->get()->keyBy('id');
        $label = fn ($id) => isset($classes[$id]) ? "{$classes[$id]->short_label} · {$classes[$id]->academic_year}" : '';

        return [
            'class_teacher' => $own->map($label)->values()->all(),
            'subjects' => $subjects->map(fn ($s) => "{$s->subject} — {$label($s->class_id)}")->values()->all(),
            'periods' => DB::table('class_routine_slots')->where('teacher_id', $e->id)->count(),
        ];
    }

    /**
     * End everything the person holds, as of the date they leave: class duty, subjects (the routine moves their periods
     * to another teacher of the subject where one is free) and any period still in their name. Past work stays theirs.
     */
    public function release(Employee $e, string $on, User $by): void
    {
        DB::transaction(function () use ($e, $on, $by) {
            foreach (SchoolClass::whereIn('id', ClassTeacherAssignment::query()->current()->where('teacher_id', $e->id)->pluck('class_id'))->get() as $class) {
                $class->assignTeacher(null, $by, $on);
            }

            foreach (ClassSubjectTeacher::query()->current()->where('teacher_id', $e->id)->get()->groupBy('class_id') as $classId => $rows) {
                $class = SchoolClass::findOrFail($classId);

                foreach ($rows->pluck('subject')->unique() as $subject) {
                    if (! in_array($subject, $class->subjects, true)) {
                        continue;
                    }

                    $stay = $class->currentSubjectTeacherLists()->get($subject, collect())->pluck('teacher_id')->reject(fn ($id) => $id === $e->id);
                    $class->setSubjectTeachers($subject, Employee::whereIn('id', $stay)->get(), $by, $on);
                }
            }

            ClassSubjectTeacher::query()->current()->where('teacher_id', $e->id)->update(['ends_on' => $on]);
            DB::table('class_routine_slots')->where('teacher_id', $e->id)->update(['teacher_id' => null]);

            // published routines are stored copies: the person comes out of those too
            foreach (\App\Models\ClassRoutine::whereNotNull('published_at')->get() as $routine) {
                $slots = collect($routine->published_slots)->map(fn ($s) => (int) ($s['teacher_id'] ?? 0) === $e->id ? ['teacher_id' => null] + $s : $s)->all();

                if ($slots != $routine->published_slots) {
                    $routine->forceFill(['published_slots' => $slots])->save();
                }
            }
        });
    }

    /** a new login for a person, or an existing account that has no HR record yet */
    public function giveLogin(Employee $e, array $d, User $by): User
    {
        $fail = fn (string $field, string $m) => throw ValidationException::withMessages([$field => $m]);

        return DB::transaction(function () use ($e, $d, $by, $fail) {
            $e = Employee::whereKey($e->id)->lockForUpdate()->firstOrFail();
            $e->user_id && $fail('email', 'This person already has a login.');
            $e->status === 'active' || $fail('email', 'Someone who has left cannot be given a login.');
            $user = User::where('email', $d['email'])->first();

            if ($user) {
                Employee::where('user_id', $user->id)->exists() && $fail('email', 'That account belongs to another person.');
                // linking hands the account's role to this record, so it is never done to an administrator by a non-administrator
                $user->isAdmin() && ! $by->isAdmin() && $fail('email', 'Only an administrator can link an administrator account.');
            } else {
                empty($d['password']) && $fail('password', 'Give a password of at least 8 characters for the new account.');
                $user = new User(['name' => $e->name_en, 'email' => $d['email'], 'password' => Hash::make($d['password']), 'role' => $d['role'], 'status' => User::STATUS_ACTIVE]);
                User::where('uid', $e->uid)->exists() || $user->uid = $e->uid;      // one ID for the person
                $user->email_verified_at = now();
                $user->save();
            }

            $e->forceFill(['user_id' => $user->id, 'email' => $e->email ?: $user->email])->save();
            AuditLog::record($e, 'hr.login_given', ['user_id' => $user->id], $by->id);

            return $user;
        });
    }
}
