<?php

namespace Tests\Feature;

use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\MakesSchoolData;
use Tests\Concerns\RecordsAttendance;
use Tests\TestCase;

class StudentPerformanceTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData, RecordsAttendance;

    private User $admin;
    private User $teacher;
    private SchoolClass $class;
    private array $kids;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        $this->teacher = $this->makeUser(User::ROLE_TEACHER, ['name' => 'Asif']);
        $this->class = $this->makeClass('Class 6', 'A', teacher: $this->teacher);
        $this->kids = [
            $this->makeStudent($this->class, 'Amina', ['roll_number' => '1']),
            $this->makeStudent($this->class, 'Babul', ['roll_number' => '2']),
        ];
    }

    private function url(array $query = []): string
    {
        return '/exam/results/performance?' . http_build_query($query + ['year' => $this->class->academic_year, 'class' => $this->class->id]);
    }

    public function test_attendance_and_class_test_marks_are_shown_and_printed(): void
    {
        $year = $this->class->academic_year;
        $this->giveMarks($this->kids[0], 'Math', 80, 'Class Test 1');
        $this->giveMarks($this->kids[1], 'Math', 40, 'Class Test 1');
        $this->recordAttendance($this->kids[0], "{$year}-02-01", 'present');
        $this->recordAttendance($this->kids[0], "{$year}-02-02", 'absent');

        $this->actingAs($this->admin)->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('Exams/Performance')
            ->where('students.total', 2)
            ->where('students.data.0.name', 'Amina')
            // English has no marks, so the test is of Math alone
            ->has('students.data.0.tests.0.subjects', 1)
            ->where('students.data.0.tests.0.total', 80)
            ->where('students.data.0.tests.0.full', 100)
            ->where('students.data.0.attendance.days', 2)
            ->where('students.data.0.attendance.present', 1)
            ->where('students.data.0.attendance.percent', 50)
            ->where('students.data.1.attendance', null));

        $this->get($this->url(['search' => 'Babul']))->assertInertia(fn (AssertableInertia $p) => $p->where('students.total', 1)->where('students.data.0.name', 'Babul'));

        $print = '/exam/print/performance?' . http_build_query(['year' => $year, 'class' => $this->class->id]);
        $this->get($print)->assertOk()->assertSee('Amina')->assertSee('Babul')->assertSee('Class Test 1');
        $this->get($print . '&student=' . $this->kids[0]->id)->assertOk()->assertSee('Amina')->assertDontSee('Babul');
        $this->get($print . '&mode=list')->assertOk()->assertSee('Class Performance')->assertSee('80/100');
    }

    public function test_a_class_teacher_sees_only_their_own_class(): void
    {
        $other = $this->makeClass('Class 7', 'A');

        $this->actingAs($this->teacher)->get($this->url())->assertOk();
        $this->get($this->url(['class' => $other->id]))->assertForbidden();
        $this->actingAs($this->makeUser())->get($this->url())->assertForbidden();
    }
}
