<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

/** Others → Exam Routine on the website: shown while a class still has a paper to sit, gone afterwards. */
class PublicExamRoutineTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private SchoolClass $a;
    private SchoolClass $b;
    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 06:00:00');
        $this->a = $this->makeClass('Class 6', 'A', 2027);
        $this->b = $this->makeClass('Class 7', 'A', 2027);
        $this->exam = Exam::create(['academic_year' => '2027', 'name' => 'Half Yearly', 'status' => 'open']);
    }

    public function test_a_draft_exam_is_not_shown_until_it_is_published(): void
    {
        $this->exam->update(['status' => 'draft']);
        $this->paper($this->a, 'Math', '2027-03-20');

        $this->get('/exam-routine')->assertOk()->assertInertia(fn ($p) => $p->where('rows.total', 0)->has('exams', 0));

        $this->exam->update(['status' => 'open']);
        $this->assertSame(1, $this->rows()['total']);
    }

    private function paper(SchoolClass $class, string $subject, string $date, ?Exam $exam = null): void
    {
        DB::table('exam_schedules')->insert(['exam_id' => ($exam ?? $this->exam)->id, 'class_id' => $class->id, 'subject_id' => Subject::findOrCreateByName($subject)->id, 'date' => $date, 'starts_at' => '10:00', 'ends_at' => '12:00']);
    }

    private function rows(string $qs = ''): array
    {
        return $this->get("/exam-routine?{$qs}")->assertOk()->viewData('page')['props']['rows'];
    }

    public function test_a_visitor_sees_each_class_that_has_a_routine_with_its_papers(): void
    {
        $this->assertSame(0, $this->rows()['total']);

        $this->paper($this->a, 'English', '2027-03-14');
        $this->paper($this->a, 'Math', '2027-03-12');
        $this->paper($this->b, 'Math', '2027-03-15');

        $rows = $this->rows();
        $this->assertSame(2, $rows['total']);
        $this->assertSame('Half Yearly', $rows['data'][0]['exam']);
        $this->assertSame(['Math', 'English'], array_column($rows['data'][0]['papers'], 'subject'));
        $this->assertSame('10:00 AM – 12:00 PM', $rows['data'][0]['papers'][0]['time']);
        $this->assertSame(['Math'], array_column($rows['data'][1]['papers'], 'subject'));
    }

    public function test_it_stays_through_the_last_exam_day_and_is_gone_the_next_day(): void
    {
        $this->paper($this->a, 'Math', '2027-03-08');
        $this->paper($this->a, 'English', '2027-03-10');

        $rows = $this->rows();
        $this->assertSame(1, $rows['total']);
        // the whole routine, the papers already sat included
        $this->assertCount(2, $rows['data'][0]['papers']);

        $this->travelTo('2027-03-11 06:00:00');
        $this->assertSame(0, $this->rows()['total']);
    }

    public function test_a_new_routine_shows_again_and_a_closed_exam_or_a_cleared_routine_does_not(): void
    {
        $this->paper($this->a, 'Math', '2027-03-01');
        $this->assertSame(0, $this->rows()['total']);

        $annual = Exam::create(['academic_year' => '2027', 'name' => 'Annual', 'status' => 'open']);
        $this->paper($this->a, 'Math', '2027-03-20', $annual);
        $rows = $this->rows();
        $this->assertSame(['Annual'], array_column($rows['data'], 'exam'));

        $annual->update(['status' => 'closed']);
        $this->assertSame(0, $this->rows()['total']);

        $annual->update(['status' => 'open']);
        DB::table('exam_schedules')->where('exam_id', $annual->id)->delete();
        $this->assertSame(0, $this->rows()['total']);
    }

    public function test_the_server_filters_and_pages(): void
    {
        foreach (range(1, 14) as $i) {
            $this->paper($this->makeClass('Class 8', "S{$i}", 2027), 'Math', '2027-03-20');
        }
        $annual = Exam::create(['academic_year' => '2027', 'name' => 'Annual', 'status' => 'open']);
        $this->paper($this->b, 'Math', '2027-03-25', $annual);

        $all = $this->rows();
        $this->assertSame(15, $all['total']);
        $this->assertCount(12, $all['data']);
        $this->assertCount(3, $this->rows('page=2')['data']);
        $this->assertSame(1, $this->rows("exam={$annual->id}")['total']);
        $this->assertSame(1, $this->rows('search=Class 7')['total']);
    }
}
