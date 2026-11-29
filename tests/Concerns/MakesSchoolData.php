<?php

namespace Tests\Concerns;

use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;

/**
 * Small builders so each test can set up exactly the school data it needs.
 */
trait MakesSchoolData
{
    protected function makeUser(string $role = User::ROLE_USER, array $attrs = []): User
    {
        $user = User::factory()->create(array_merge([
            'role'   => $role,
            'status' => User::STATUS_ACTIVE,
        ], $attrs));

        if ($role === User::ROLE_TEACHER) {
            $this->hrRecord($user);
        }

        return $user;
    }

    /** the HR record behind an account (made once) */
    protected function hrRecord(User $user, array $attrs = []): \App\Models\Hr\Employee
    {
        $record = \App\Models\Hr\Employee::where('user_id', $user->id)->first();

        if (! $record) {
            $record = new \App\Models\Hr\Employee($attrs + ['user_id' => $user->id, 'kind' => 'teacher', 'name_en' => $user->name, 'status' => $user->status === User::STATUS_ACTIVE ? 'active' : 'resigned']);
            // an HR id is never the login's id: code that confuses the two must fail
            $record->id = max((int) \App\Models\Hr\Employee::max('id'), $user->id) + 1000;
            $record->save();
        }

        return $record;
    }

    /** Pass `teacher: $user` (or attrs['teacher']) to make that user the class teacher. */
    protected function makeClass(string $name = 'Class 1', ?string $section = 'A', ?int $year = null, array $attrs = [], ?User $teacher = null): SchoolClass
    {
        $teacher ??= $attrs['teacher'] ?? null;
        $subjects = $attrs['subjects'] ?? ['Math', 'English'];
        unset($attrs['teacher'], $attrs['subjects']);

        $class = SchoolClass::create(array_merge([
            'class_name'    => $name,
            'section'       => $section,
            'academic_year' => (string) ($year ?? now()->year),
            'status'        => 'active',
        ], $attrs));

        $class->syncSubjects($subjects);

        if ($teacher) {
            $this->hrRecord($teacher);
            $class->assignTeacher($teacher);
        }

        return $class->fresh();
    }

    /** enter one subject mark for a student in an exam of the class's year (the exam is created when needed) */
    protected function giveMarks(Student $student, string $subject, float $mark, string $exam = 'Final Examination'): \App\Models\Exam
    {
        $e = \App\Models\Exam::firstOrCreate(['academic_year' => (string) $student->academic_year, 'name' => $exam], ['status' => 'open', 'is_final' => $exam === 'Final Examination']);
        $key = ['exam_id' => $e->id, 'class_id' => $student->class_id];
        \Illuminate\Support\Facades\DB::table('exam_classes')->insertOrIgnore($key);
        \App\Models\ExamMark::create($key + ['student_id' => $student->id, 'subject_id' => \App\Models\Subject::findOrCreateByName($subject)->id, 'component_type_id' => 0, 'marks' => $mark]);

        return $e;
    }

    /**
     * What is needed to take money: a fiscal year around today and a bKash method beside cash.
     *
     * @return array{cash:int, bkash:int}  payment method ids
     */
    protected function openBooks(): array
    {
        \App\Models\Accounts\FiscalYear::firstOrCreate(['name' => 'Test year'], ['starts_on' => now()->subYear()->toDateString(), 'ends_on' => now()->addYear()->toDateString(), 'is_active' => true]);
        $bkash = \App\Models\Accounts\PaymentMethod::where('kind', 'mobile_banking')->firstOrFail();

        if (! $bkash->is_active) {
            $ledger = \App\Models\Accounts\Account::create(['code' => 'T-BKASH', 'name_en' => 'bKash', 'type' => 'asset']);
            $wallet = \App\Models\Accounts\CashAccount::create(['type' => 'wallet', 'name' => 'bKash', 'account_id' => $ledger->id, 'wallet_provider' => 'bKash', 'account_number' => '017']);
            $bkash->update(['name' => 'bKash', 'cash_account_id' => $wallet->id, 'is_active' => true]);
        }

        return ['cash' => (int) \App\Models\Accounts\PaymentMethod::where('kind', 'cash')->value('id'), 'bkash' => $bkash->id];
    }

    protected function makeStudent(SchoolClass $class, string $name = 'Test Student', array $attrs = []): Student
    {
        static $n = 0;
        $n++;

        return Student::create(array_merge([
            'student_name'   => $name,
            'student_id'     => sprintf('T-%05d', $n),
            'academic_year'  => (int) $class->academic_year,
            'class_id'       => $class->id,
            'roll_number'    => (string) $n,
            'admission_date' => now()->toDateString(),
            'status'         => 'active',
        ], $attrs));
    }
}
