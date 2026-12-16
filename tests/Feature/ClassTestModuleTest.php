<?php

namespace Tests\Feature;

use App\Models\ClassTest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesTeachingData;
use Tests\TestCase;

class ClassTestModuleTest extends TestCase
{
    use RefreshDatabase, MakesTeachingData;

    private array $kids;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-15 08:00:00');
        $this->setUpTeaching();                                   // the teacher has Mathematics of Class 6 A
        $this->kids = [
            $this->makeStudent($this->class, 'Amina', ['roll_number' => '1']),
            $this->makeStudent($this->class, 'Babul', ['roll_number' => '2']),
        ];
    }

    private function row(array $more = []): array
    {
        return array_merge(['class_id' => $this->class->id, 'subject_id' => $this->math->id, 'title' => 'Class Test 1', 'date' => '2026-03-15', 'full_marks' => 20], $more);
    }

    private function made(): ClassTest
    {
        $this->actingAs($this->teacher)->post(route('class-tests.store'), $this->row())->assertRedirect();

        return ClassTest::firstOrFail();
    }

    public function test_a_teacher_sees_only_their_own_subject_and_makes_a_test(): void
    {
        $this->actingAs($this->teacher)->get(route('class-tests'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('ClassTest/Index')
            ->has('options', 1)->where('options.0.subject', 'Mathematics')->where('options.0.next', 1));

        $test = $this->made();
        $this->assertSame($this->teacher->employeeId(), $test->teacher_id);
        $this->get(route('class-tests'))->assertInertia(fn (Assert $p) => $p->where('options.0.next', 2)->has('rows.data', 1)->where('rows.data.0.students', 2)->where('rows.data.0.entered', 0));

        // another teacher's subject cannot be tested, nor another's test opened
        $this->actingAs($this->other)->post(route('class-tests.store'), $this->row())->assertForbidden();
        $this->actingAs($this->other)->get(route('class-tests.show', $test->id))->assertForbidden();
        $this->actingAs($this->other)->putJson(route('class-tests.marks', $test->id), ['rows' => [['student_id' => $this->kids[0]->id, 'mark' => 5]]])->assertForbidden();
        $this->actingAs($this->makeUser())->get(route('class-tests'))->assertForbidden();

        // the office makes one for the subject teacher
        $this->actingAs($this->admin)->post(route('class-tests.store'), $this->row(['title' => 'By office']))->assertRedirect();
        $this->assertSame($this->teacher->employeeId(), ClassTest::where('title', 'By office')->value('teacher_id'));
    }

    public function test_marks_are_entered_changed_and_checked(): void
    {
        $test = $this->made();
        [$amina, $babul] = $this->kids;
        $save = fn (array $rows) => $this->actingAs($this->teacher)->putJson(route('class-tests.marks', $test->id), ['rows' => $rows]);

        $save([['student_id' => $amina->id, 'mark' => 21]])->assertStatus(422);
        $save([['student_id' => $amina->id, 'mark' => 18.5], ['student_id' => $babul->id, 'absent' => true]])->assertOk()
            ->assertJsonPath('stats.entered', 2)->assertJsonPath('stats.absent', 1)->assertJsonPath('stats.highest', 18.5);

        $this->get(route('class-tests.show', $test->id))->assertOk()->assertInertia(fn (Assert $p) => $p->component('ClassTest/Marks')
            ->has('students.data', 2)->where('students.data.0.mark', 18.5)->where('students.data.1.absent', true));
        $this->get(route('class-tests.show', ['test' => $test->id, 'search' => 'Babul']))->assertInertia(fn (Assert $p) => $p->has('students.data', 1));

        // emptying a box takes the mark away
        $save([['student_id' => $amina->id, 'mark' => null]])->assertOk()->assertJsonPath('stats.entered', 1);

        // full marks cannot fall below a mark already given
        $save([['student_id' => $amina->id, 'mark' => 15]])->assertOk();
        $this->putJson(route('class-tests.update', $test->id), ['title' => 'CT', 'date' => '2026-03-15', 'full_marks' => 10])->assertStatus(422);
    }

    public function test_the_result_gives_a_position_by_marks(): void
    {
        $test = $this->made();
        [$amina, $babul] = $this->kids;
        $chitra = $this->makeStudent($this->class, 'Chitra', ['roll_number' => '3']);
        $dipu = $this->makeStudent($this->class, 'Dipu', ['roll_number' => '4']);
        $emon = $this->makeStudent($this->class, 'Emon', ['roll_number' => '5']);
        $this->actingAs($this->teacher)->putJson(route('class-tests.marks', $test->id), ['rows' => [
            ['student_id' => $amina->id, 'mark' => 12], ['student_id' => $babul->id, 'mark' => 18],
            ['student_id' => $chitra->id, 'mark' => 18], ['student_id' => $dipu->id, 'absent' => true], ['student_id' => $emon->id, 'mark' => 9],
        ]])->assertOk();

        $this->get(route('class-tests.result', $test->id))->assertOk()->assertInertia(fn (Assert $p) => $p->component('ClassTest/Result')
            ->where('students.data', fn ($rows) => collect($rows)->map(fn ($r) => [$r['name'], $r['position']])->all()
                === [['Babul', 1], ['Chitra', 1], ['Amina', 3], ['Emon', 4], ['Dipu', null]]));
        // a search does not change anyone's position
        $this->get(route('class-tests.result', ['test' => $test->id, 'search' => 'Emon']))->assertInertia(fn (Assert $p) => $p->has('students.data', 1)->where('students.data.0.position', 4));
        $this->get(route('class-tests.result.print', $test->id))->assertOk()->assertSeeInOrder(['Babul', 'Chitra', 'Amina', 'Emon', 'Dipu', 'Absent']);

        $this->actingAs($this->other)->get(route('class-tests.result', $test->id))->assertForbidden();
        $this->actingAs($this->other)->get(route('class-tests.result.print', $test->id))->assertForbidden();
    }

    public function test_the_list_is_filtered_and_paged_on_the_server(): void
    {
        $test = $this->made();

        foreach (range(2, 25) as $n) {
            ClassTest::create($this->row(['title' => "Class Test {$n}", 'teacher_id' => $this->teacher->employeeId()]));
        }

        $this->actingAs($this->teacher)->putJson(route('class-tests.marks', $test->id), ['rows' => array_map(fn ($k) => ['student_id' => $k->id, 'mark' => 10], $this->kids)])->assertOk();

        $this->get(route('class-tests'))->assertInertia(fn (Assert $p) => $p->has('rows.data', 20)->where('rows.total', 25));
        $this->get(route('class-tests', ['page' => 2]))->assertInertia(fn (Assert $p) => $p->has('rows.data', 5));
        $this->get(route('class-tests', ['state' => 'done']))->assertInertia(fn (Assert $p) => $p->where('rows.total', 1)->where('rows.data.0.title', 'Class Test 1'));
        $this->get(route('class-tests', ['state' => 'pending']))->assertInertia(fn (Assert $p) => $p->where('rows.total', 24));
        $this->get(route('class-tests', ['search' => 'Test 25']))->assertInertia(fn (Assert $p) => $p->where('rows.total', 1));
    }

    public function test_the_marks_show_in_student_performance_and_go_with_the_test(): void
    {
        $test = $this->made();
        [$amina, $babul] = $this->kids;
        $this->actingAs($this->teacher)->putJson(route('class-tests.marks', $test->id), ['rows' => [['student_id' => $amina->id, 'mark' => 16], ['student_id' => $babul->id, 'absent' => true]]])->assertOk();

        $query = ['year' => '2026', 'class' => $this->class->id];
        $this->actingAs($this->admin)->get(route('exam.results.performance', $query))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('available.0.name', 'Class Tests')->where('students.data.0.tests.0.total', 16)->where('students.data.0.tests.0.full', 20)
            ->where('students.data.0.percent', 80)->where('students.data.1.tests.0.subjects.0.absent', true));
        $this->get(route('exam.print.performance', $query))->assertOk()->assertSee('Class Test 1');
        $this->get(route('exam.print.performance', $query + ['mode' => 'list']))->assertOk()->assertSee('16/20');

        $this->actingAs($this->teacher)->delete(route('class-tests.destroy', $test->id))->assertRedirect(route('class-tests'));
        $this->assertSame(0, DB::table('class_test_marks')->count());
    }
}
