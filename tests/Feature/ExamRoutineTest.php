<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

/** Exam Routine: the date and time of each paper, filtered and paged on the server, changed one by one. */
class ExamRoutineTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;
    private User $teacher;
    private SchoolClass $a;
    private SchoolClass $b;
    private Exam $exam;
    private int $math;
    private int $english;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        $this->teacher = $this->makeUser(User::ROLE_TEACHER);
        $this->a = $this->makeClass('Class 6', 'A', 2027, teacher: $this->teacher);
        $this->b = $this->makeClass('Class 7', 'A', 2027);
        $this->math = Subject::findOrCreateByName('Math')->id;
        $this->english = Subject::findOrCreateByName('English')->id;

        $this->actingAs($this->admin)->post('/exam', ['academic_year' => '2027', 'name' => 'Half Yearly', 'weight' => 40, 'is_final' => false, 'class_ids' => [$this->a->id, $this->b->id]])
            ->assertSessionHasNoErrors();
        $this->exam = Exam::firstOrFail();
    }

    private function add(SchoolClass $class, int $subject, string $date, ?string $from = '10:00', ?string $to = '12:00')
    {
        return $this->actingAs($this->admin)->post('/exam/routine', ['exam_id' => $this->exam->id, 'class_id' => $class->id, 'subject_id' => $subject, 'date' => $date, 'starts_at' => $from, 'ends_at' => $to]);
    }

    private function rows(string $qs = '', ?User $as = null): array
    {
        return $this->actingAs($as ?? $this->admin)->get("/exam/routine?exam={$this->exam->id}&{$qs}")->assertOk()->viewData('page')['props']['rows'];
    }

    public function test_a_paper_is_added_and_listed_with_all_classes_together_or_one_class(): void
    {
        $this->add($this->a, $this->math, '2027-03-07')->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->add($this->b, $this->english, '2027-03-08')->assertSessionHasNoErrors();

        $all = $this->rows();
        $this->assertSame(2, $all['total']);
        $this->assertSame(['Math', 'English'], array_column($all['data'], 'subject'));       // in date order
        $this->assertSame('10:00 AM – 12:00 PM', $all['data'][0]['time']);

        $this->assertSame(['English'], array_column($this->rows("class={$this->b->id}")['data'], 'subject'));
        $this->assertSame(['Math'], array_column($this->rows('date=2027-03-07')['data'], 'subject'));
        $this->assertSame(['English'], array_column($this->rows('q=Eng')['data'], 'subject'));
    }

    public function test_pages_come_from_the_server(): void
    {
        foreach (range(1, 25) as $i) {
            DB::table('exam_schedules')->insert(['exam_id' => $this->exam->id, 'class_id' => $this->a->id, 'subject_id' => Subject::findOrCreateByName("Paper {$i}")->id,
                'date' => sprintf('2027-04-%02d', $i), 'created_at' => now(), 'updated_at' => now()]);
        }

        $first = $this->rows();
        $this->assertSame(25, $first['total']);
        $this->assertCount(20, $first['data']);
        $this->assertCount(5, $this->rows('page=2')['data']);
    }

    public function test_two_papers_of_a_class_cannot_overlap_and_a_paper_ends_after_it_starts(): void
    {
        $this->add($this->a, $this->math, '2027-03-07', '10:00', '12:00');
        $this->add($this->a, $this->english, '2027-03-07', '11:00', '13:00')->assertSessionHasErrors('starts_at');
        $this->add($this->a, $this->english, '2027-03-07', '12:00', '11:00')->assertSessionHasErrors('ends_at');
        $this->add($this->a, $this->english, '2027-03-07', '12:00', '14:00')->assertSessionHasNoErrors();   // right after is fine
        $this->add($this->b, $this->math, '2027-03-07', '10:00', '12:00')->assertSessionHasNoErrors();      // another class is fine

        $this->add($this->a, $this->math, '2027-03-09')->assertSessionHasErrors('subject_id');              // already has a date
    }

    public function test_only_a_subject_the_class_offers_can_be_added(): void
    {
        $art = Subject::findOrCreateByName('Art')->id;
        $this->add($this->a, $art, '2027-03-07')->assertSessionHasErrors('subject_id');
    }

    public function test_a_paper_is_moved_and_deleted(): void
    {
        $this->add($this->a, $this->math, '2027-03-07');
        $id = DB::table('exam_schedules')->value('id');

        $this->actingAs($this->admin)->put("/exam/routine/{$id}", ['date' => '2027-03-10', 'starts_at' => '09:00', 'ends_at' => '11:00'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, '10 Mar 2027'));
        $this->assertDatabaseHas('exam_schedules', ['id' => $id, 'starts_at' => '09:00', 'ends_at' => '11:00']);

        $this->actingAs($this->admin)->delete("/exam/routine/{$id}")->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('exam_schedules', ['id' => $id]);
    }

    public function test_a_paper_on_an_off_day_is_flagged(): void
    {
        // the default week runs Sunday to Thursday: 2027-03-05 is a Friday
        $this->add($this->a, $this->math, '2027-03-05')->assertSessionHas('success', fn ($m) => str_contains($m, 'that day is off'));
        $this->assertSame('Weekly off day', $this->rows()['data'][0]['off']);
    }

    public function test_a_teacher_reads_only_their_classes_and_cannot_change_anything(): void
    {
        $this->add($this->a, $this->math, '2027-03-07');
        $this->add($this->b, $this->math, '2027-03-08');

        $this->assertSame([$this->a->id], array_column($this->rows('', $this->teacher)['data'], 'class_id'));

        $id = DB::table('exam_schedules')->value('id');
        $this->actingAs($this->teacher)->post('/exam/routine', ['exam_id' => $this->exam->id, 'class_id' => $this->a->id, 'subject_id' => $this->english, 'date' => '2027-03-09'])->assertForbidden();
        $this->actingAs($this->teacher)->put("/exam/routine/{$id}", ['date' => '2027-03-09'])->assertForbidden();
        $this->actingAs($this->teacher)->delete("/exam/routine/{$id}")->assertForbidden();
    }

    public function test_several_classes_can_be_ticked_for_the_list_and_the_print_and_existing_papers_are_offered_for_change(): void
    {
        $this->add($this->a, $this->math, '2027-03-07');
        $this->add($this->b, $this->english, '2027-03-08');

        $both = "classes[]={$this->a->id}&classes[]={$this->b->id}";
        $this->assertSame(2, $this->rows($both)['total']);
        $this->assertSame(1, $this->rows("classes[]={$this->b->id}")['total']);

        $html = $this->actingAs($this->admin)->get("/exam/routine/print?exam={$this->exam->id}&{$both}")->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, '<div class="sheet">'));
        $one = $this->actingAs($this->admin)->get("/exam/routine/print?exam={$this->exam->id}&classes[]={$this->a->id}")->getContent();
        $this->assertSame(1, substr_count($one, '<div class="sheet">'));

        // the page tells the form which subject already has a date
        $props = $this->actingAs($this->admin)->get("/exam/routine?exam={$this->exam->id}")->viewData('page')['props'];
        $this->assertSame('2027-03-07', $props['scheduled'][$this->a->id][$this->math]['date']);

        // a class the teacher may not see is refused
        $this->actingAs($this->teacher)->get("/exam/routine/print?exam={$this->exam->id}&classes[]={$this->b->id}")->assertForbidden();
    }

    public function test_the_print_is_class_wise_and_lists_subjects_still_without_a_date(): void
    {
        $this->add($this->a, $this->math, "2027-03-07");

        $html = $this->actingAs($this->admin)->get("/exam/routine/print?exam={$this->exam->id}")->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, "<div class=\"sheet\">"));                 // both classes, a page each
        $this->assertStringContainsString("07 Mar 2027", $html);
        $this->assertStringContainsString("Date to be announced:</b> English", $html);

        $one = $this->actingAs($this->admin)->get("/exam/routine/print?exam={$this->exam->id}&class={$this->a->id}")->assertOk()->getContent();
        $this->assertSame(1, substr_count($one, "<div class=\"sheet\">"));

        // a teacher prints only their own class
        $this->actingAs($this->teacher)->get("/exam/routine/print?exam={$this->exam->id}&class={$this->b->id}")->assertForbidden();
        $this->assertSame(1, substr_count($this->actingAs($this->teacher)->get("/exam/routine/print?exam={$this->exam->id}")->getContent(), "<div class=\"sheet\">"));
    }

    public function test_the_whole_class_routine_is_saved_at_once_with_off_days_noted_and_blank_subjects_left_alone(): void
    {
        $this->actingAs($this->admin)->post('/exam/routine/bulk', ['exam_id' => $this->exam->id, 'class_id' => $this->a->id, 'papers' => [
            ['subject_id' => $this->math, 'date' => '2027-03-07', 'starts_at' => '10:00', 'ends_at' => '12:00'],
            ['subject_id' => $this->english, 'date' => '2027-03-05', 'starts_at' => '10:00', 'ends_at' => '12:00'],   // a Friday: off
        ]])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, '2 subjects') && str_contains($m, 'off day'));
        $this->assertSame(2, DB::table('exam_schedules')->count());

        // saving again changes, never doubles; a subject sent without a date keeps its paper
        $this->actingAs($this->admin)->post('/exam/routine/bulk', ['exam_id' => $this->exam->id, 'class_id' => $this->a->id, 'papers' => [
            ['subject_id' => $this->math, 'date' => '2027-03-08', 'starts_at' => '09:00', 'ends_at' => '11:00'],
            ['subject_id' => $this->english, 'date' => ''],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('exam_schedules')->count());
        $this->assertDatabaseHas('exam_schedules', ['subject_id' => $this->math, 'date' => '2027-03-08', 'starts_at' => '09:00']);
        $this->assertDatabaseHas('exam_schedules', ['subject_id' => $this->english, 'date' => '2027-03-05']);
    }

    public function test_the_class_routine_refuses_two_papers_at_one_time_and_an_unknown_subject(): void
    {
        $post = fn (array $papers) => $this->actingAs($this->admin)->post('/exam/routine/bulk', ['exam_id' => $this->exam->id, 'class_id' => $this->a->id, 'papers' => $papers]);

        $post([
            ['subject_id' => $this->math, 'date' => '2027-03-07', 'starts_at' => '10:00', 'ends_at' => '12:00'],
            ['subject_id' => $this->english, 'date' => '2027-03-07', 'starts_at' => '11:00', 'ends_at' => '13:00'],
        ])->assertSessionHasErrors('papers.1.starts_at');
        $post([['subject_id' => $this->math, 'date' => '']])->assertSessionHasErrors('papers');
        $post([['subject_id' => Subject::findOrCreateByName('Art')->id, 'date' => '2027-03-07']])->assertSessionHasErrors('papers.0.date');
        $this->assertSame(0, DB::table('exam_schedules')->count());
    }

    public function test_the_create_page_lists_the_subjects_and_the_off_days_and_only_a_manager_may_use_it(): void
    {
        $this->add($this->a, $this->math, '2027-03-07');
        $props = $this->actingAs($this->admin)->get("/exam/routine/create?exam={$this->exam->id}&class={$this->a->id}")->assertOk()->viewData('page')['props'];

        $this->assertEqualsCanonicalizing(['Math', 'English'], array_column($props['papers'], 'name'));
        $this->assertSame('2027-03-07', collect($props['papers'])->firstWhere('name', 'Math')['date']);
        $this->assertSame('Weekly off day', ((array) $props['off'])['2027-03-05'] ?? null);

        $days = $this->actingAs($this->admin)->getJson("/exam/routine/days?exam_id={$this->exam->id}&class_id={$this->a->id}&from=2027-03-01&to=2027-03-10")->assertOk()->json('off');
        $this->assertArrayHasKey('2027-03-05', $days);
        $this->assertArrayNotHasKey('2027-03-07', $days);

        // who else sits an exam that day, and a class to copy from
        $this->add($this->b, $this->math, '2027-03-07', '10:00', '12:00');
        $props = $this->actingAs($this->admin)->get("/exam/routine/create?exam={$this->exam->id}&class={$this->a->id}")->viewData('page')['props'];
        $busy = ((array) $props['busy'])['2027-03-07'];
        $this->assertSame(1, count($busy));
        $this->assertStringContainsString('Class 7', $busy[0]['class']);
        $this->assertSame(['Math 10:00–12:00'], $busy[0]['papers']);
        $this->assertSame([$this->b->id], array_column($props['sources'], 'id'));
        $copy = $this->actingAs($this->admin)->getJson("/exam/routine/source?exam_id={$this->exam->id}&class_id={$this->b->id}")->assertOk()->json();
        $this->assertSame([['subject_id' => $this->math, 'date' => '2027-03-07', 'starts_at' => '10:00', 'ends_at' => '12:00']], $copy);
        $this->actingAs($this->teacher)->getJson("/exam/routine/source?exam_id={$this->exam->id}&class_id={$this->b->id}")->assertForbidden();

        // a class with other subjects is not offered: only a class with exactly the same subjects can be copied
        $other = $this->makeClass('Class 8', 'A', 2027, ['subjects' => ['Math']]);
        DB::table('exam_classes')->insert(['exam_id' => $this->exam->id, 'class_id' => $other->id]);
        $this->add($other, $this->math, '2027-03-09');
        $props = $this->actingAs($this->admin)->get("/exam/routine/create?exam={$this->exam->id}&class={$this->a->id}")->viewData('page')['props'];
        $this->assertSame([$this->b->id], array_column($props['sources'], 'id'));

        $this->actingAs($this->teacher)->get("/exam/routine/create?exam={$this->exam->id}&class={$this->a->id}")->assertForbidden();
        $this->actingAs($this->teacher)->post('/exam/routine/bulk', ['exam_id' => $this->exam->id, 'class_id' => $this->a->id, 'papers' => [['subject_id' => $this->math, 'date' => '2027-03-07']]])->assertForbidden();
    }

    public function test_the_class_wise_view_gives_one_sheet_per_class_and_a_class_can_be_cleared(): void
    {
        $this->add($this->a, $this->math, '2027-03-08');
        $this->add($this->a, $this->english, '2027-03-07');
        $this->add($this->b, $this->math, '2027-03-09');

        $sheets = $this->actingAs($this->admin)->get("/exam/routine?exam={$this->exam->id}&view=class")->assertOk()->viewData('page')['props']['sheets'];
        $this->assertSame(2, $sheets['total']);
        $first = $sheets['data'][0];
        $this->assertSame(['English', 'Math'], array_column($first['rows'], 'subject'));       // in date order
        $this->assertSame(2, $first['dated']);
        $this->assertCount(1, $sheets['data']);                                              // one class on each page
        $props = $this->actingAs($this->admin)->get("/exam/routine?exam={$this->exam->id}")->viewData('page')['props'];
        $this->assertCount(2, $props['order']);
        $this->assertArrayHasKey('name', $props['school']);

        $only = $this->actingAs($this->admin)->get("/exam/routine?exam={$this->exam->id}&classes[]={$this->b->id}")->viewData('page')['props']['sheets'];
        $this->assertSame([$this->b->id], array_column($only['data'], 'class_id'));

        $this->actingAs($this->teacher)->delete("/exam/routine/class/{$this->a->id}", ['exam_id' => $this->exam->id])->assertForbidden();
        $this->actingAs($this->admin)->delete("/exam/routine/class/{$this->a->id}", ['exam_id' => $this->exam->id])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(0, DB::table('exam_schedules')->where('class_id', $this->a->id)->count());
        $this->assertSame(1, DB::table('exam_schedules')->where('class_id', $this->b->id)->count());
    }
}
