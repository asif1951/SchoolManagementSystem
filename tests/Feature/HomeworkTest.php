<?php

namespace Tests\Feature;

use App\Models\Homework;
use App\Services\RoutineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesTeachingData;
use Tests\TestCase;

class HomeworkTest extends TestCase
{
    use RefreshDatabase, MakesTeachingData;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-15 08:00:00');                 // a Sunday
        $this->setUpTeaching();
        $this->routineOn($this->class, 'Mathematics', $this->teacher, [0, 2]);    // Sunday, Tuesday
        $this->routineOn($this->class, 'English', $this->other, [1]);             // Monday
    }

    private function row(array $more = []): array
    {
        return array_merge(['date' => '2026-03-15', 'class_id' => $this->class->id, 'subject_id' => $this->math->id, 'body' => 'Solve exercise 3', 'due_on' => '2026-03-17'], $more);
    }

    public function test_the_day_lists_only_the_subjects_of_the_routine(): void
    {
        $this->actingAs($this->teacher)->get(route('homework'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Homework/Index')
            ->has('cards', 1)->where('cards.0.subject', 'Mathematics')->where('cards.0.homework', null)->where('cards.0.next_class', '2026-03-17')
            ->where('summary.total', 1)->where('summary.given', 0));

        // Monday is English: nothing for the maths teacher, one card for the English teacher
        $this->actingAs($this->teacher)->get(route('homework', ['date' => '2026-03-16']))->assertInertia(fn (Assert $p) => $p->has('cards', 0));
        $this->actingAs($this->other)->get(route('homework', ['date' => '2026-03-16']))->assertInertia(fn (Assert $p) => $p->has('cards', 1)->where('cards.0.subject', 'English'));
        // Friday has no school
        $this->actingAs($this->teacher)->get(route('homework', ['date' => '2026-03-20']))->assertInertia(fn (Assert $p) => $p->has('cards', 0)->where('closed', 'Weekly off day'));
    }

    public function test_a_teacher_gives_changes_and_deletes_homework(): void
    {
        $this->actingAs($this->teacher)->putJson(route('homework.save'), $this->row())->assertOk();
        $this->actingAs($this->teacher)->putJson(route('homework.save'), $this->row(['body' => 'Solve exercise 4']))->assertOk();

        $this->assertSame(1, Homework::count());
        $this->assertSame('Solve exercise 4', Homework::first()->body);
        $this->assertSame($this->teacher->employeeId(), Homework::first()->teacher_id);

        $this->actingAs($this->teacher)->get(route('homework.list'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Homework/List')->has('rows.data', 1));
        $this->actingAs($this->other)->get(route('homework.list'))->assertInertia(fn (Assert $p) => $p->has('rows.data', 0));
        $this->actingAs($this->other)->deleteJson(route('homework.destroy', Homework::first()->id))->assertForbidden();

        $this->actingAs($this->teacher)->deleteJson(route('homework.destroy', Homework::first()->id))->assertOk();
        $this->assertSame(0, Homework::count());
    }

    public function test_only_a_subject_of_that_day_and_only_your_own(): void
    {
        $this->actingAs($this->teacher)->putJson(route('homework.save'), $this->row(['date' => '2026-03-16', 'due_on' => null]))->assertStatus(422);
        $this->actingAs($this->other)->putJson(route('homework.save'), $this->row())->assertForbidden();
        $this->actingAs($this->teacher)->putJson(route('homework.save'), $this->row(['body' => '']))->assertStatus(422);
        $this->actingAs($this->teacher)->putJson(route('homework.save'), $this->row(['date' => '2026-03-01', 'due_on' => null]))->assertForbidden();   // too old
        $this->assertSame(0, Homework::count());

        // the admin gives it for the teacher
        $this->actingAs($this->admin)->putJson(route('homework.save'), $this->row())->assertOk();
        $this->assertSame($this->teacher->employeeId(), Homework::first()->teacher_id);
    }

    public function test_one_save_gives_it_to_other_sections_too(): void
    {
        $b = $this->makeClass('Class 6', 'B', 2026, ['subjects' => ['Mathematics']]);
        $b->assignSubjectTeacher('Mathematics', $this->teacher);
        $this->routineOn($b, 'Mathematics', $this->teacher, [0], 1);

        $this->actingAs($this->teacher)->get(route('homework'))->assertInertia(fn (Assert $p) => $p->has('cards', 2)->where('cards.0.sections.0.id', $b->id));
        $this->actingAs($this->teacher)->putJson(route('homework.save'), $this->row(['also' => [$b->id]]))->assertOk()->assertJsonCount(2, 'saved');
        $this->assertSame(2, Homework::count());
    }

    public function test_the_day_is_filtered_and_paged_on_the_server(): void
    {
        foreach (range(1, 13) as $n) {
            $class = $this->makeClass("Class {$n}", 'P', 2026, ['subjects' => ['English']]);
            $this->routineOn($class, 'English', $this->other, [0], 0);
            app(RoutineService::class)->clearAll($class);
            app(RoutineService::class)->setCell($class, 0, app(RoutineService::class)->periodsForClass($class)->first()->id, 'English', null, null);
        }

        // 13 classes without a teacher plus the maths class: two pages for the admin
        $this->actingAs($this->admin)->get(route('homework'))->assertInertia(fn (Assert $p) => $p->has('cards', 12)
            ->where('pager.total', 14)->where('pager.last_page', 2)->where('summary.total', 14));
        $this->actingAs($this->admin)->get(route('homework', ['page' => 2]))->assertInertia(fn (Assert $p) => $p->has('cards', 2));
        $this->actingAs($this->admin)->get(route('homework', ['subject' => $this->math->id]))->assertInertia(fn (Assert $p) => $p->has('cards', 1)
            ->where('pager.total', 1)->where('cards.0.subject', 'Mathematics'));
        $this->actingAs($this->admin)->get(route('homework', ['status' => 'given']))->assertInertia(fn (Assert $p) => $p->has('cards', 0)->where('summary.total', 14));
    }

    public function test_the_published_routine_is_followed(): void
    {
        $svc = app(RoutineService::class);
        $svc->publish($this->class, $this->admin);
        $svc->clearAll($this->class);                             // the draft is being reworked

        $this->actingAs($this->teacher)->get(route('homework'))->assertInertia(fn (Assert $p) => $p->has('cards', 1));
    }

    public function test_people_without_the_permission_are_kept_out(): void
    {
        $this->actingAs($this->makeUser())->get(route('homework'))->assertForbidden();
        $this->actingAs($this->makeUser())->putJson(route('homework.save'), $this->row())->assertForbidden();
    }
}
