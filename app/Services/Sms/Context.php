<?php

namespace App\Services\Sms;

use App\Models\Student;
use App\Services\IdCards\CardPeople;
use Illuminate\Support\Facades\DB;

/** The real details a message is filled with. Everything comes from the records; nothing is typed in twice. */
final class Context
{
    private ?string $school = null;

    /** profile_id => unpaid fees, loaded once */
    private ?array $dues = null;

    /** @var array<int,object> student_id => result row of the chosen exam */
    private array $results = [];

    public function __construct(private ?int $examId = null, private ?string $date = null)
    {
    }

    public function school(): string
    {
        return $this->school ??= (string) app(CardPeople::class)->school()['school_name'];
    }

    public function forStudent(Student $s, array $extra = []): array
    {
        $s->loadMissing('schoolClass');
        $c = $s->schoolClass;

        return $extra + [
            'student_name' => $s->student_name, 'student_id' => $s->student_id, 'name' => $s->student_name,
            'guardian_name' => $s->guardian_name ?: ($s->father_name ?: ($s->mother_name ?: 'Guardian')),
            'class_name' => $c?->class_label ?? '', 'section_name' => $c?->section_label ?? '', 'roll_number' => (string) $s->roll_number,
            'attendance_date' => $this->day($this->date), 'date' => $this->day(null), 'school_name' => $this->school(),
            'due_amount' => $this->due($s), 'exam_name' => $this->exam(), 'result' => $this->result($s),
        ];
    }

    public function forPerson(string $name, array $extra = []): array
    {
        return $extra + ['name' => $name, 'student_name' => $name, 'guardian_name' => $name, 'school_name' => $this->school(), 'date' => $this->day(null), 'attendance_date' => $this->day($this->date)];
    }

    private function day(?string $d): string
    {
        return ($d ? \Illuminate\Support\Carbon::parse($d) : now('Asia/Dhaka'))->format('d-m-Y');
    }

    private function due(Student $s): string
    {
        $this->dues ??= DB::table('fee_dues')->whereNull('cancelled_at')->where('balance', '>', 0)->groupBy('profile_id')->selectRaw('profile_id, sum(balance) as due')->pluck('due', 'profile_id')->all();

        return rtrim(rtrim(number_format((float) ($this->dues[$s->profile_id] ?? 0), 2, '.', ''), '0'), '.') ?: '0';
    }

    private function exam(): string
    {
        return $this->examId ? (string) DB::table('exams')->where('id', $this->examId)->value('name') : '';
    }

    private function result(Student $s): string
    {
        if (! $this->examId) {
            return '';
        }
        $r = $this->results[$s->id] ??= DB::table('exam_results')->where(['exam_id' => $this->examId, 'student_id' => $s->id])->first() ?: (object) [];
        if (! isset($r->status)) {
            return '';
        }

        return trim($r->status . ($r->gpa !== null ? ', GPA ' . $r->gpa : '') . ($r->grade ? ' (' . $r->grade . ')' : '') . ($r->position ? ', position ' . $r->position : ''));
    }
}
