<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One entry of an Information, Admission or Academic page: text, a file, or both. On the website while it is published. */
class WebsiteDocument extends Model
{
    /** the pages of the Information menu: address => heading */
    public const INFORMATION = [
        'teaching-permission' => 'Teaching Permission & Recognition Letter',
        'nationalization' => 'Nationalization',
        'statistics-report' => 'Statistics Report',
        'govt-approval' => 'Govt. Approval Letter',
        'mpo-information' => 'MPO Information',
        'citizen-charter' => 'Citizen Charter',
    ];

    /** the pages of the Admission menu ("Why Study Here" has its own points) */
    public const ADMISSION = [
        'how-to-apply' => 'How to Apply',
        'admission-test' => 'Admission Test',
        'admission-policy' => 'Admission Policy',
        'registration-system' => 'Registration System',
        'admission-notice' => 'Admission Notice',
        'admission-result' => 'Admission Result',
    ];

    /** the pages of the Academic menu that are written by hand (the others show the routine, calendar, syllabus and HR) */
    public const ACADEMIC = [
        'academic-rules' => 'Academic Rules',
        'leave-information' => 'Leave Information',
    ];

    /** the pages of the Student menu that are written by hand (Tuition Fees shows Fee Setup, Exam Schedule the exam routines) */
    public const STUDENT = [
        'mobile-banking' => 'Mobile Banking',
        'daily-activities' => 'Daily Activities',
        'student-uniform' => 'Student Uniform',
        'exam-system' => 'Exam System',
        'rules-and-regulations' => 'Rules & Regulations',
        'scholarship' => 'Scholarship',
    ];

    /** the pages of the Result menu that are added by hand (Exam, Academic and Class Test Result show what is published) */
    public const RESULT = [
        'board-exam-result' => 'Board Exam Result',
        'evaluation-result' => 'Evaluation Result',
        'scholarship-result' => 'Scholarship Result',
    ];

    /** menu => its pages */
    public const GROUPS = ['information' => self::INFORMATION, 'admission' => self::ADMISSION, 'academic' => self::ACADEMIC, 'student' => self::STUDENT, 'result' => self::RESULT];

    public const KINDS = self::INFORMATION + self::ADMISSION + self::ACADEMIC + self::STUDENT + self::RESULT;

    public static function groupOf(string $kind): string
    {
        foreach (self::GROUPS as $group => $kinds) {
            if (isset($kinds[$kind])) {
                return $group;
            }
        }

        return 'information';
    }

    protected $fillable = ['kind', 'title', 'body', 'authority', 'memo_no', 'issued_on', 'file', 'published'];

    protected $casts = [
        'issued_on' => 'date:Y-m-d',
        'published' => 'boolean',
    ];
}
