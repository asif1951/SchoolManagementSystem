<?php

namespace Database\Seeders;

use App\Models\Hr\Employee;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\Concerns\MakesHrTeachers;
use Database\Seeders\Concerns\GeneratesBangladeshiData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Bulk teachers. Each one is an HR record (shown on the website) with a login (role "teacher") and a subject, which the
 * SubjectTeacherSeeder uses to decide who teaches what.
 *
 * All new accounts share ONE random password, printed once at the end of the run.
 * Existing accounts are never changed. The number of teachers is config('demo.teachers').
 */
class TeacherSeeder extends Seeder
{
    use GeneratesBangladeshiData, MakesHrTeachers;

    /** how many teachers of each specialty a 40-teacher school has */
    private const SPECIALTIES = [
        'Bangla' => 4, 'English' => 4, 'Mathematics' => 4, 'Science' => 3, 'Bangladesh & Global Studies' => 2,
        'Religion' => 3, 'ICT' => 2, 'Physical Education' => 1, 'Arts & Crafts' => 1, 'Agricultural Studies' => 1,
        'Home Science' => 1, 'Work & Life Oriented Education' => 1, 'Physics' => 2, 'Chemistry' => 2, 'Biology' => 2,
        'Higher Mathematics' => 1, 'Accounting' => 2, 'Business Entrepreneurship' => 1, 'Finance & Banking' => 1,
        'Production Management & Marketing' => 1, 'Civics & Citizenship' => 1, 'Geography & Environment' => 1,
        'History of Bangladesh & World Civilization' => 1, 'Economics' => 1,
    ];

    private const QUALIFICATIONS = [
        'B.Sc. (Hons), M.Sc., B.Ed.', 'B.A. (Hons), M.A., B.Ed.', 'B.Com. (Hons), M.Com., B.Ed.',
        'B.Sc. in CSE, M.Ed.', 'B.S.S. (Hons), M.S.S., B.Ed.', 'B.A. (Hons), M.A.', 'B.Sc. (Hons), M.Sc.',
    ];

    private const DESIGNATIONS = ['Assistant Teacher', 'Assistant Teacher', 'Assistant Teacher', 'Senior Teacher', 'Senior Teacher', 'Assistant Head Teacher'];

    public function run(): void
    {
        mt_srand(20260101);

        $count = max(1, (int) config('demo.teachers', 40));

        // spread specialties evenly: one of each subject first, then the second of each, and so on
        $queue = [];
        for ($round = 0; count($queue) < $count; $round++) {
            $progress = false;
            foreach (self::SPECIALTIES as $subject => $weight) {
                if ($weight > $round) {
                    $queue[] = $subject;
                    $progress = true;
                }
            }
            if (! $progress) {            // more teachers than the usual mix: start the mix again
                $round = -1;
            }
        }

        $password = Str::password(12, symbols: false);
        $hash     = Hash::make($password);
        $created  = 0;

        for ($i = 0; $i < $count; $i++) {
            $gender    = $this->chance(55) ? 'male' : 'female';
            $name      = $this->personName($gender);
            $full      = ($gender === 'male' && $this->chance(60) ? 'Md. ' : '') . $name['full'];
            $email     = $this->slug($name['first'] . '.' . $name['last']) . ($i + 1) . '@school.test';
            $specialty = $queue[$i];

            $created += User::where('email', $email)->exists() ? 0 : 1;

            $this->hrTeacher($full, $email, $hash, [
                'gender'          => ucfirst($gender),
                'designation'     => $this->pick(self::DESIGNATIONS),
                'subject_id'      => Subject::findOrCreateByName($specialty)->id,
                'education'       => [['degree' => $this->pick(self::QUALIFICATIONS)]],
                'joining_date'    => (now()->year - mt_rand(2, 25)) . '-01-15',
                'bio'             => "Teaches {$specialty}.",
                'phone'           => $this->phone(),
                'show_on_website' => true,
                'website_contact' => true,
                'website_order'   => $i + 1,
            ]);
        }

        $this->command?->info("Teachers: {$created} new accounts, " . Employee::teachers()->count() . ' current teachers in HR.');

        if ($created > 0) {
            $this->command?->warn("Password for the {$created} new teacher accounts: {$password}   (sign in with their email, e.g. " . User::where('role', 'teacher')->where('email', 'like', '%@school.test')->orderByDesc('id')->value('email') . ')');
        }
    }
}
