<?php

namespace Database\Seeders\Concerns;

use App\Models\Hr\Employee;
use App\Models\Hr\HrOption;
use App\Models\User;

/** Demo teachers the way the system makes them: an HR record first, with its login. Existing ones are reused. */
trait MakesHrTeachers
{
    /**
     * @param  string  $password  plain or already hashed
     * @param  array<string,mixed>  $hr  extra HR fields; `designation` is a name
     */
    protected function hrTeacher(string $name, string $email, string $password, array $hr = []): Employee
    {
        $user = User::where('email', $email)->first();

        if (! $user) {
            $user = new User(['name' => $name, 'email' => $email, 'role' => User::ROLE_TEACHER, 'status' => User::STATUS_ACTIVE]);
            $user->password = $password;
            $user->email_verified_at = now();
            $user->save();
        }

        if ($record = Employee::where('user_id', $user->id)->first()) {
            return $record;
        }

        $designation = $hr['designation'] ?? 'Assistant Teacher';
        unset($hr['designation']);
        $n = (int) $user->id;

        return Employee::create($hr + [
            'user_id' => $user->id, 'kind' => 'teacher', 'name_en' => $user->name, 'email' => $email, 'status' => 'active',
            'gender' => $n % 2 ? 'Male' : 'Female', 'phone' => '017' . str_pad((string) (10000000 + $n), 8, '0', STR_PAD_LEFT),
            'joining_date' => (2008 + $n % 16) . '-0' . (1 + $n % 9) . '-01',
            'designation_id' => HrOption::firstOrCreate(['group' => 'teacher_designation', 'name' => $designation], ['sort_order' => 90])->id,
        ]);
    }
}
