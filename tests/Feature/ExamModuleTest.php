<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamComponentType;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\Exams\Results;
use App\Support\SheetStream;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class ExamModuleTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;
    private User $classTeacher;
    private User $mathTeacher;
    private SchoolClass $class;
    /** @var array<int,Student> */
    private array $kids;
    private int $math;
    private int $english;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        $this->classTeacher = $this->makeUser(User::ROLE_TEACHER, ['name' => 'Asif']);
        $this->mathTeacher = $this->makeUser(User::ROLE_TEACHER, ['name' => 'Rahim']);
        $this->class = $this->makeClass('Class 6', 'A', teacher: $this->classTeacher);
        $this->class->assignSubjectTeacher('Math', $this->mathTeacher);
        $this->kids = [
            $this->makeStudent($this->class, 'Kid A', ['roll_number' => '1', 'date_of_birth' => '2015-01-01', 'father_name' => 'Secret Father']),
            $this->makeStudent($this->class, 'Kid B', ['roll_number' => '2', 'date_of_birth' => '2015-02-02']),
            $this->makeStudent($this->class, 'Kid C', ['roll_number' => '3', 'date_of_birth' => '2015-03-03']),
        ];
        $this->math = Subject::findOrCreateByName('Math')->id;
        $this->english = Subject::findOrCreateByName('English')->id;
    }

    private function payload(array $over = []): array
    {
        return $over + ['academic_year' => (string) $this->class->academic_year, 'name' => 'Half Yearly', 'weight' => 40, 'is_final' => false, 'class_ids' => [$this->class->id]];
    }

    private function exam(string $status = 'open'): Exam
    {
        $this->actingAs($this->admin)->post('/exam', $this->payload())->assertSessionHasNoErrors();
        $exam = Exam::firstOrFail();
        $exam->update(['status' => $status]);

        return $exam;
    }

    /** @param array<int,float|string> $values by student index; 'AB' = absent */
    private function save(User $by, Exam $exam, int $subject, array $values, int $revision = 0, int $component = 0)
    {
        $rows = [];

        foreach ($values as $i => $v) {
            $rows[] = ['student_id' => $this->kids[$i]->id, 'absent' => $v === 'AB', 'marks' => $v === 'AB' ? [] : [$component => $v]];
        }

        return $this->actingAs($by)->put('/exam/marks', ['exam' => $exam->id, 'class' => $this->class->id, 'subjects' => [['id' => $subject, 'revision' => $revision, 'rows' => $rows]]]);
    }

    private function fill(Exam $exam): void
    {
        $this->save($this->admin, $exam, $this->math, [90, 50, 20])->assertSessionHasNoErrors();
        $this->save($this->admin, $exam, $this->english, [85, 60, 'AB'])->assertSessionHasNoErrors();
    }

    private function action(Exam $exam, string $action, array $over = [])
    {
        return $this->actingAs($this->admin)->post('/exam/results/action', $over + ['exam' => $exam->id, 'action' => $action, 'classes' => [$this->class->id]]);
    }

    // ------------------------------------------------------------------ setup

    public function test_an_exam_is_created_as_a_draft_with_its_classes_and_validated(): void
    {
        $exam = $this->exam('draft');

        $this->assertSame(1, DB::table('exam_classes')->where('exam_id', $exam->id)->count());
        $this->actingAs($this->admin)->post('/exam', $this->payload(['name' => ' half  yearly ']))->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post('/exam', $this->payload(['name' => 'X', 'weight' => 101, 'class_ids' => []]))->assertSessionHasErrors(['weight', 'class_ids']);
        $other = $this->makeClass('Class 6', 'B', 2001);
        $this->actingAs($this->admin)->post('/exam', $this->payload(['name' => 'Y', 'class_ids' => [$other->id]]))->assertSessionHasErrors('class_ids.0');
        $this->actingAs($this->classTeacher)->post('/exam', $this->payload(['name' => 'Z']))->assertForbidden();
        $this->assertSame(1, Exam::count());
    }

    public function test_only_one_exam_a_year_is_final(): void
    {
        $first = $this->exam();
        $first->update(['is_final' => true]);
        $this->actingAs($this->admin)->post('/exam', $this->payload(['name' => 'Annual', 'is_final' => true]))->assertSessionHasNoErrors();

        $this->assertFalse($first->fresh()->is_final);
        $this->assertSame(1, Exam::where('is_final', true)->count());
    }

    public function test_an_exam_with_marks_cannot_be_deleted_made_draft_or_lose_the_class(): void
    {
        $exam = $this->exam();
        $this->save($this->admin, $exam, $this->math, [90])->assertSessionHasNoErrors();
        $other = $this->makeClass('Class 7', 'A');

        $this->actingAs($this->admin)->delete("/exam/{$exam->id}")->assertSessionHasErrors('exam');
        $this->actingAs($this->admin)->post("/exam/{$exam->id}/status", ['status' => 'draft'])->assertSessionHasErrors('exam');
        $this->actingAs($this->admin)->put("/exam/{$exam->id}", $this->payload(['class_ids' => [$other->id]]))->assertSessionHasErrors('class_ids');
        $this->assertSame(1, Exam::count());
        $this->actingAs($this->admin)->delete("/classes/{$this->class->id}");
        $this->assertNotNull($this->class->fresh());
    }

    public function test_mark_parts_and_dates_are_configured_copied_and_then_protected(): void
    {
        $exam = $this->exam();
        $b = $this->makeClass('Class 6', 'B');
        $this->actingAs($this->admin)->put("/exam/{$exam->id}", $this->payload(['class_ids' => [$this->class->id, $b->id]]))->assertSessionHasNoErrors();
        [$cq, $mcq] = [ExamComponentType::orderBy('id')->first()->id, ExamComponentType::orderBy('id')->skip(1)->first()->id];
        $config = fn (array $subjects, array $copy = []) => $this->actingAs($this->admin)->put("/exam/{$exam->id}/config", ['class_id' => $this->class->id, 'copy_to' => $copy, 'subjects' => $subjects]);
        $math = ['id' => $this->math, 'date' => '2026-06-01', 'starts_at' => '10:00', 'ends_at' => '13:00', 'parts' => [['component' => $cq, 'full' => 70, 'pass' => 23], ['component' => $mcq, 'full' => 30, 'pass' => 10]]];

        $config([['id' => $this->math, 'parts' => [['component' => $cq, 'full' => 50, 'pass' => 60]]]])->assertSessionHasErrors('subjects');
        $config([['id' => $this->math, 'parts' => [['component' => $cq, 'full' => 50, 'pass' => 1], ['component' => $cq, 'full' => 50, 'pass' => 1]]]])->assertSessionHasErrors('subjects');
        $config([$math, ['id' => $this->english, 'date' => '2026-06-01', 'starts_at' => '12:00', 'ends_at' => '14:00', 'parts' => []]])->assertSessionHasErrors('subjects');
        $config([$math], [$b->id])->assertSessionHasNoErrors();

        $this->assertSame(4, DB::table('exam_papers')->count());
        $this->assertSame(2, DB::table('exam_schedules')->count());

        $this->save($this->admin, $exam, $this->math, [60], 0, $cq)->assertSessionHasNoErrors();
        $this->save($this->admin, $exam, $this->math, [75], 1, $cq)->assertSessionHasErrors('marks');       // above the part's full marks
        $this->save($this->admin, $exam, $this->math, [10], 1, 0)->assertSessionHasErrors('marks');         // no such part
        $config([['id' => $this->math, 'parts' => []]])->assertSessionHasErrors('subjects');
        $this->assertSame(4, DB::table('exam_papers')->count());
    }

    // ------------------------------------------------------------------ marks

    public function test_a_subject_teacher_enters_and_sees_only_their_subject(): void
    {
        $exam = $this->exam();
        $this->save($this->mathTeacher, $exam, $this->math, [70, 80])->assertSessionHasNoErrors();
        $this->save($this->mathTeacher, $exam, $this->english, [70])->assertSessionHasErrors('marks');
        $this->assertSame(2, DB::table('exam_marks')->count());

        $this->actingAs($this->mathTeacher)->get("/exam/marks/class-entry?exam={$exam->id}&class={$this->class->id}")->assertOk()
            ->assertInertia(function ($page) {
                $sheet = $page->toArray()['props']['sheet'];
                $this->assertSame([$this->math], array_column($sheet['subjects'], 'id'));
                $this->assertStringNotContainsString('Secret Father', json_encode($sheet));
            });
        $this->actingAs($this->mathTeacher)->get("/exam/marks/entry?exam={$exam->id}&class={$this->class->id}&subject={$this->english}")->assertForbidden();
        $this->actingAs($this->mathTeacher)->get("/exam/results/class-wise?exam={$exam->id}&class={$this->class->id}")->assertForbidden();
        $this->actingAs($this->mathTeacher)->get("/exam/print/tabulation?exam={$exam->id}&class={$this->class->id}")->assertForbidden();
    }

    public function test_marks_are_validated_and_a_stale_screen_cannot_overwrite(): void
    {
        $exam = $this->exam();

        foreach ([-1, 101] as $bad) {
            $this->save($this->admin, $exam, $this->math, [50, $bad])->assertSessionHasErrors('marks');
        }

        $this->assertSame(0, DB::table('exam_marks')->count());                          // all or nothing
        $this->save($this->admin, $exam, $this->math, [50])->assertSessionHasNoErrors();
        $this->save($this->admin, $exam, $this->math, [99])->assertSessionHasErrors('marks');   // still on revision 0
        $this->assertEquals(50, DB::table('exam_marks')->value('marks'));

        $stranger = $this->makeStudent($this->makeClass('Class 7', 'A'), 'Other');
        $this->actingAs($this->admin)->put('/exam/marks', ['exam' => $exam->id, 'class' => $this->class->id, 'subjects' => [['id' => $this->math, 'revision' => 1, 'rows' => [['student_id' => $stranger->id, 'marks' => [0 => 5]]]]]])
            ->assertSessionHasErrors('marks');

        // absent removes the mark and records the absence
        $this->save($this->admin, $exam, $this->math, ['AB'], 1)->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('exam_marks')->count());
        $this->assertDatabaseHas('exam_attendance', ['student_id' => $this->kids[0]->id, 'present' => false]);
    }

    public function test_draft_closed_locked_and_published_sheets_refuse_changes(): void
    {
        $exam = $this->exam('draft');
        $this->save($this->admin, $exam, $this->math, [50])->assertSessionHasErrors('marks');
        $exam->update(['status' => 'closed']);
        $this->save($this->classTeacher, $exam, $this->math, [50])->assertSessionHasErrors('marks');
        $exam->update(['status' => 'open']);
        $this->save($this->mathTeacher, $exam, $this->math, [50])->assertSessionHasNoErrors();

        $lock = fn (User $by, bool $value) => $this->actingAs($by)->post('/exam/marks/lock', ['exam' => $exam->id, 'class' => $this->class->id, 'subjects' => [$this->math], 'lock' => $value]);
        $lock($this->mathTeacher, true)->assertSessionHasNoErrors();
        $this->save($this->admin, $exam, $this->math, [60], 2)->assertSessionHasErrors('marks');
        $lock($this->mathTeacher, false)->assertForbidden();
        $lock($this->admin, false)->assertSessionHasNoErrors();
        $this->save($this->admin, $exam, $this->math, [60], 3)->assertSessionHasNoErrors();
    }

    // ------------------------------------------------------------------ results

    public function test_results_are_graded_ranked_and_incomplete_is_not_ranked(): void
    {
        $exam = $this->exam();
        $this->save($this->admin, $exam, $this->math, [90, 50, 20]);
        $this->save($this->admin, $exam, $this->english, [85, 60]);

        $rows = collect(app(Results::class)->compute($exam, $this->class)['rows'])->keyBy('name');

        $this->assertSame(['Passed', 5.0, 1], [$rows['Kid A']['status'], $rows['Kid A']['gpa'], $rows['Kid A']['position']]);
        $this->assertSame(['Passed', 3.25, 2], [$rows['Kid B']['status'], $rows['Kid B']['gpa'], $rows['Kid B']['position']]);
        $this->assertSame(['Incomplete', null], [$rows['Kid C']['status'], $rows['Kid C']['position']]);

        $this->save($this->admin, $exam, $this->english, [2 => 'AB'], 1);
        $kid = collect(app(Results::class)->compute($exam, $this->class)['rows'])->firstWhere('name', 'Kid C');
        $this->assertSame(['Failed', 0.0, 3], [$kid['status'], $kid['gpa'], $kid['position']]);
    }

    public function test_publishing_needs_a_current_processed_result_and_locks_the_marks(): void
    {
        $exam = $this->exam();
        $this->save($this->admin, $exam, $this->math, [90, 50, 20]);

        $this->action($exam, 'publish')->assertSessionHasErrors('result');                 // not processed
        $this->action($exam, 'process')->assertSessionHas('success');
        $this->action($exam, 'publish')->assertSessionHasErrors('result');                 // incomplete marks
        $this->save($this->admin, $exam, $this->english, [85, 60, 40]);
        $this->action($exam, 'publish')->assertSessionHasErrors('result');                 // stale
        $this->action($exam, 'process');
        $this->action($exam, 'publish')->assertSessionHas('success');

        $this->save($this->admin, $exam, $this->math, [10], 1)->assertSessionHasErrors('marks');
        $this->action($exam, 'process')->assertSessionHasErrors('result');
        $this->actingAs($this->admin)->put('/exam/policy', ['academic_year' => $exam->academic_year, 'require_component_pass' => false, 'grading_scale_id' => DB::table('grading_scales')->value('id') ?? 0,
            'optional_rule' => 'none', 'optional_threshold' => 2, 'attendance_marks' => 0])->assertSessionHasErrors();
        $this->actingAs($this->classTeacher)->post('/exam/results/action', ['exam' => $exam->id, 'action' => 'unpublish', 'classes' => [$this->class->id]])->assertForbidden();

        $this->action($exam, 'unpublish')->assertSessionHas('success');
        $this->save($this->admin, $exam, $this->math, [10], 1)->assertSessionHasNoErrors();
    }

    public function test_the_public_sees_only_published_results_with_id_and_birth_date(): void
    {
        $exam = $this->exam();
        $this->fill($exam);
        $this->action($exam, 'process');
        $ask = fn (array $over = []) => $this->postJson('/result/fetch', $over + ['exam' => $exam->id, 'student_id' => $this->kids[0]->student_id, 'date_of_birth' => '2015-01-01']);
        auth()->logout();

        $ask()->assertNotFound();                                                          // not published yet
        $this->action($exam, 'publish', ['accept_incomplete' => true])->assertSessionHas('success');
        auth()->logout();

        $res = $ask()->assertOk();
        $this->assertSame('Kid A', $res->json('student.name'));
        $this->assertEquals(5, $res->json('summary.gpa'));
        $this->assertStringNotContainsString('Secret Father', $res->getContent());
        $this->assertStringNotContainsString('2015-01-01', $res->getContent());

        $ask(['date_of_birth' => '2015-02-02'])->assertNotFound();
        $ask(['student_id' => (string) $this->kids[0]->id])->assertNotFound();
        $this->postJson('/result/fetch', ['exam' => $exam->id, 'student_id' => $this->kids[0]->student_id])->assertStatus(422);
        $this->get('/result')->assertOk();
    }

    public function test_promotion_reads_the_final_exam(): void
    {
        $exam = $this->exam();
        $this->fill($exam);
        $this->assertSame([], app(Results::class)->forPromotion($this->class));
        $exam->update(['is_final' => true]);

        $out = app(Results::class)->forPromotion($this->class);
        $this->assertSame('Passed', $out[$this->kids[0]->id]['status']);
        $this->assertSame('Failed', $out[$this->kids[2]->id]['status']);
    }

    // ------------------------------------------------------------------ import and export

    private function csv(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'm') . '.csv';
        SheetStream::writeCsv($rows, $path);

        return new UploadedFile($path, 'marks.csv', 'text/csv', null, true);
    }

    public function test_an_import_is_checked_first_and_saved_through_the_mark_rules(): void
    {
        $exam = $this->exam();
        $this->save($this->admin, $exam, $this->math, [90]);
        $file = $this->csv([['Roll', 'Name', 'Math', 'English'], ['1', 'Kid A', '90', '75'], ['2', 'Kid B', '300', 'AB'], ['9', 'Nobody', '1', '1']]);

        $res = $this->actingAs($this->admin)->post('/exam/results/import/preview', ['exam' => $exam->id, 'class' => $this->class->id, 'file' => $file])->assertOk();

        $this->assertSame(1, $res->json('unchanged'));
        $this->assertSame(2, $res->json('error_count'));
        $this->assertSame(1, DB::table('exam_marks')->count());                          // nothing saved yet

        $this->actingAs($this->admin)->put('/exam/marks', ['exam' => $exam->id, 'class' => $this->class->id, 'subjects' => $res->json('subjects')])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('exam_marks')->count());
        $this->assertDatabaseHas('exam_attendance', ['student_id' => $this->kids[1]->id, 'subject_id' => $this->english, 'present' => false]);

        // a subject teacher cannot bring in another subject
        $this->actingAs($this->mathTeacher)->post('/exam/results/import/preview', ['exam' => $exam->id, 'class' => $this->class->id, 'file' => $this->csv([['Roll', 'English'], ['1', '10']])])->assertStatus(422);
    }

    public function test_a_draft_exam_explains_why_nothing_can_be_imported(): void
    {
        $exam = $this->exam('draft');
        $q = "exam={$exam->id}&class={$this->class->id}";

        $this->actingAs($this->admin)->get("/exam/results/import?{$q}")->assertOk()->assertInertia(fn ($page) => $page->where('blocked', fn ($m) => str_contains($m, 'draft')));
        $this->actingAs($this->admin)->get("/exam/results/import/template?{$q}")->assertRedirect()->assertSessionHas('error');
    }

    public function test_templates_and_exports_download(): void
    {
        $exam = $this->exam();
        $this->fill($exam);
        $q = "exam={$exam->id}&class={$this->class->id}";

        $this->actingAs($this->admin)->get("/exam/results/import/template?{$q}")->assertOk()->assertDownload("marks-{$exam->id}-{$this->class->id}.xlsx");

        foreach (['result', 'subjects'] as $content) {
            $this->actingAs($this->admin)->get("/exam/results/export/file?exam={$exam->id}&content={$content}&format=csv")->assertOk();
        }

        $this->actingAs($this->mathTeacher)->get("/exam/results/export/file?exam={$exam->id}&content=result&format=csv")->assertForbidden();
    }

    // ------------------------------------------------------------------ hall

    public function test_admit_cards_hold_students_with_dues_until_a_reason_is_given(): void
    {
        $exam = $this->exam();
        app(\App\Services\AdmissionPayments::class)->setFees((string) $this->class->academic_year, [$this->class->class_name => 500]);
        // an admission fee that is set but not raised as a due is not owed yet: the admit card agrees with Fee Collection
        $this->actingAs($this->admin)->get("/exam/admit-cards?exam={$exam->id}&class={$this->class->id}")
            ->assertInertia(fn ($page) => $page->where('students.0.dues', fn ($d) => (float) $d === 0.0));
        // a due raised in the fee module (500 unpaid)
        $kid = $this->kids[0]->fresh();     // with its profile id, as the screen sees the student
        DB::table('fee_dues')->insert(['student_id' => $kid->id, 'profile_id' => $kid->profile_id ?: $kid->id, 'fee_head_id' => DB::table('fee_heads')->value('id'), 'class_id' => $this->class->id,
            'academic_year' => $this->class->academic_year, 'period_key' => 'a', 'period_label' => 'a', 'period_start' => "{$this->class->academic_year}-01-01", 'due_date' => "{$this->class->academic_year}-01-10",
            'amount' => 500, 'waiver' => 0, 'paid' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $due = app(\App\Services\DuesService::class)->raised($kid);
        $issue = fn (array $over = []) => $this->actingAs($this->admin)->post('/exam/admit-cards', $over + ['exam' => $exam->id, 'class' => $this->class->id, 'students' => [$this->kids[0]->id]]);

        $this->assertEquals(500, $due);
        $list = $this->actingAs($this->admin)->get("/exam/admit-cards?exam={$exam->id}&class={$this->class->id}")->viewData('page')['props']['students'];
        $this->assertEquals(500, collect($list)->firstWhere('id', $this->kids[0]->id)['dues']);        // only the student whose due was raised owes
        $issue()->assertSessionHas('error');
        $this->assertSame(0, DB::table('exam_admit_cards')->count());

        $issue(['dues_note' => 'Guardian will pay next week'])->assertSessionHas('success');
        $issue(['dues_note' => 'again']);
        $this->assertSame(1, DB::table('exam_admit_cards')->count());
        $this->actingAs($this->admin)->get("/exam/print/admit-cards?exam={$exam->id}&class={$this->class->id}")->assertOk()->assertSee('Kid A')->assertDontSee('Kid B');
        $this->actingAs($this->classTeacher)->get("/exam/admit-cards?exam={$exam->id}")->assertForbidden();
        $this->actingAs($this->admin)->post('/exam/admit-cards/revoke', ['exam' => $exam->id, 'class' => $this->class->id, 'students' => [$this->kids[0]->id]])->assertSessionHas('success');
        $this->assertSame(0, DB::table('exam_admit_cards')->count());
    }

    public function test_the_seat_plan_mixes_classes_and_respects_capacity(): void
    {
        $exam = $this->exam();
        $b = $this->makeClass('Class 7', 'A');
        foreach (range(1, 3) as $i) {
            $this->makeStudent($b, "Seven {$i}", ['roll_number' => (string) $i]);
        }
        $this->actingAs($this->admin)->put("/exam/{$exam->id}", $this->payload(['class_ids' => [$this->class->id, $b->id]]));
        $room = ['name' => 'Room 1', 'bench_rows' => 1, 'bench_columns' => 2, 'per_bench' => 2, 'is_active' => true];
        $this->actingAs($this->admin)->post('/exam/rooms', $room)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/exam/rooms', $room)->assertSessionHasErrors('name');
        $first = DB::table('exam_rooms')->value('id');
        $arrange = fn (array $rooms) => $this->actingAs($this->admin)->post('/exam/seat-plan', ['exam' => $exam->id, 'classes' => [$this->class->id, $b->id], 'rooms' => $rooms]);

        $arrange([$first])->assertSessionHasErrors('rooms');                              // 6 students, 4 seats
        $this->actingAs($this->admin)->post('/exam/rooms', ['name' => 'Room 2'] + $room);
        $arrange(DB::table('exam_rooms')->pluck('id')->all())->assertSessionHas('success');

        $this->assertSame(6, DB::table('exam_seats')->count());
        $bench = DB::table('exam_seats')->where(['room_id' => $first, 'bench_row' => 1, 'bench_column' => 1])->pluck('class_id');
        $this->assertCount(2, $bench->unique());
        $this->actingAs($this->admin)->delete("/exam/rooms/{$first}")->assertSessionHasErrors('room');
        $this->actingAs($this->admin)->get("/exam/print/seat-plan?exam={$exam->id}")->assertOk()->assertSee('Room 2');
        $this->actingAs($this->admin)->get("/exam/seat-plan?exam={$exam->id}")->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $p) => $p->has('seated', 2));

        // seat tokens: one for each seated student, for all classes or the chosen one
        $all = $this->actingAs($this->admin)->get("/exam/print/seat-tokens?exam={$exam->id}")->assertOk()->assertSee('Seven 1')->getContent();
        $this->assertSame(6, substr_count($all, 'class="token"'));
        $one = $this->actingAs($this->admin)->get("/exam/print/seat-tokens?exam={$exam->id}&class={$b->id}")->assertOk()->getContent();
        $this->assertSame(3, substr_count($one, 'class="token"'));
        $this->actingAs($this->makeUser(\App\Models\User::ROLE_CASHIER))->get("/exam/print/seat-tokens?exam={$exam->id}")->assertForbidden();
    }

    public function test_the_user_chooses_which_class_sits_on_the_left_middle_and_right_of_every_bench(): void
    {
        $exam = $this->exam();
        $b = $this->makeClass('Class 7', 'A');
        foreach (range(1, 2) as $i) {
            $this->makeStudent($b, "Seven {$i}", ['roll_number' => (string) $i]);
        }
        $this->actingAs($this->admin)->put("/exam/{$exam->id}", $this->payload(['class_ids' => [$this->class->id, $b->id]]));
        $room = DB::table('exam_rooms')->insertGetId(['name' => 'Room 1', 'bench_rows' => 2, 'bench_columns' => 2, 'per_bench' => 3, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);   // 4 benches, 3 seats each
        $post = fn (array $columns, ?array $classes = null) => $this->actingAs($this->admin)->post('/exam/seat-plan', ['exam' => $exam->id, 'classes' => $classes ?? [$this->class->id, $b->id], 'rooms' => [$room], 'mode' => 'bench', 'columns' => $columns]);
        $places = fn (int $class) => DB::table('exam_seats')->where('class_id', $class)->pluck('place')->unique()->values()->all();

        $post([[$this->class->id]])->assertSessionHasErrors('columns');                            // class B has no place on the bench
        $post([[$this->class->id, $b->id], [$b->id]])->assertSessionHasErrors('columns');          // one class on two places
        $this->assertSame(0, DB::table('exam_seats')->count());

        // class A (3 students) on the left, class B (2 students) on the right
        $post([[$this->class->id], [], [$b->id]])->assertSessionHasNoErrors();
        $this->assertSame([1], $places($this->class->id));
        $this->assertSame([3], $places($b->id));
        $this->assertSame(0, DB::table('exam_seats')->where('place', 2)->count());                 // the middle stays empty
        $this->assertSame([[1, 1], [1, 2], [2, 1]], DB::table('exam_seats')->where('class_id', $this->class->id)->orderBy('bench_row')->orderBy('bench_column')->get(['bench_row', 'bench_column'])->map(fn ($s) => [$s->bench_row, $s->bench_column])->all());

        // class B again, now in the middle: class A stays on the left of the same benches
        $post([[], [$b->id]], [$b->id])->assertSessionHasNoErrors();
        $this->assertSame([1], $places($this->class->id));
        $this->assertSame([2], $places($b->id));
        $this->assertSame(5, DB::table('exam_seats')->count());

        // five students on the left need five benches; the room has four: refused, and nothing is changed
        $post([[$this->class->id, $b->id]])->assertSessionHasErrors('rooms');
        $this->assertSame(5, DB::table('exam_seats')->count());
        $this->assertSame([2], $places($b->id));

        // the page tells which classes are seated, and where
        $props = $this->actingAs($this->admin)->get("/exam/seat-plan?exam={$exam->id}")->assertOk()->viewData('page')['props'];
        $this->assertSame(3, ((array) $props['done'])[$this->class->id]['n']);
        $this->assertSame(['Room 1'], ((array) $props['done'])[$b->id]['rooms']);
    }

    public function test_a_room_is_filled_then_the_rest_move_on_and_classmates_are_kept_apart(): void
    {
        $exam = $this->exam();
        $b = $this->makeClass('Class 7', 'A');
        foreach (range(1, 5) as $i) {
            $this->makeStudent($b, "Seven {$i}", ['roll_number' => (string) $i]);
        }
        $this->actingAs($this->admin)->put("/exam/{$exam->id}", $this->payload(['class_ids' => [$this->class->id, $b->id]]));
        $room = fn (string $name, int $rows, int $cols, int $per) => DB::table('exam_rooms')->insertGetId(['name' => $name, 'bench_rows' => $rows, 'bench_columns' => $cols, 'per_bench' => $per, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $big = $room('Room 1', 1, 3, 2);     // 6 seats
        $small = $room('Room 2', 1, 1, 2);   // 2 seats
        $last = $room('Room 3', 1, 1, 2);    // 2 seats
        $arrange = fn (array $classes, array $rooms, string $mode = 'together') => $this->actingAs($this->admin)->post('/exam/seat-plan', ['exam' => $exam->id, 'classes' => $classes, 'rooms' => $rooms, 'mode' => $mode]);

        $arrange([$this->class->id, $b->id], [$big, $small])->assertSessionHasNoErrors();         // 3 + 5 = 8 students, 8 seats
        $this->assertSame(8, DB::table('exam_seats')->count());
        $inRoom = fn (int $id) => DB::table('exam_seats')->where('room_id', $id)->count();
        $this->assertSame([6, 2], [$inRoom($big), $inRoom($small)]);

        // arranging one class again keeps the seats of the other classes: class A still holds 3 seats of the big room
        $arrange([$b->id], [$small, $last])->assertSessionHasErrors('rooms');                      // 4 free seats for 5 students
        $arrange([$b->id], [$big])->assertSessionHasErrors('rooms');                               // 3 free seats for 5 students
        $this->assertSame(8, DB::table('exam_seats')->count());                                    // a refused plan changes nothing
        $arrange([$b->id], [$big, $small])->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('exam_seats')->where('class_id', $this->class->id)->count());   // class A was left as it was
        $this->assertSame(5, DB::table('exam_seats')->where('class_id', $b->id)->count());

        // rooms are filled in the order given; the smaller class is never beside a classmate
        $arrange([$this->class->id, $b->id], [$small, $big], 'mix')->assertSessionHasNoErrors();
        $this->assertSame(2, $inRoom($small));
        $seats = DB::table('exam_seats')->where('room_id', $big)->orderBy('bench_column')->orderBy('place')->pluck('class_id')->all();   // 1 row: left to right
        $this->assertCount(6, $seats);
        foreach ($seats as $i => $c) {
            $i && $c === $this->class->id && $this->assertNotSame($c, $seats[$i - 1], "two classmates sit side by side at seat {$i}");
        }

        // class-wise and door prints, for all classes or the ticked ones
        $door = $this->actingAs($this->admin)->get("/exam/print/seat-plan?exam={$exam->id}&mode=door")->assertOk()->assertSee('Room 1')->assertSee('Room 2')->getContent();
        $this->assertSame(2, substr_count($door, '<div class="sheet">'));
        $one = $this->actingAs($this->admin)->get("/exam/print/seat-plan?exam={$exam->id}&mode=class&classes[]={$b->id}")->assertOk()->assertSee('Seven 1')->assertSee('01 – 05')->assertDontSee('Kid A')->getContent();
        $this->assertSame(1, substr_count($one, '<div class="sheet">'));
        $this->actingAs($this->admin)->get("/exam/print/seat-plan?exam={$exam->id}&mode=class")->assertOk()->assertSee('Kid A');
        $this->actingAs($this->admin)->get("/exam/seat-plan?exam={$exam->id}&classes[]={$b->id}")->assertOk()
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $p) => $p->has('rows.data', 5)->has('plan', 2)->where('counts.' . $b->id, 5));
    }

    public function test_exam_attendance_is_recorded_and_summarised(): void
    {
        $exam = $this->exam();
        $this->save($this->admin, $exam, $this->english, [50]);
        $attend = fn (User $by, int $subject, array $present) => $this->actingAs($by)->post('/exam/attendance', ['exam' => $exam->id, 'class' => $this->class->id, 'subject' => $subject,
            'rows' => collect($present)->map(fn ($p, $i) => ['student_id' => $this->kids[$i]->id, 'present' => $p])->values()->all()]);

        $attend($this->mathTeacher, $this->math, [true, true, false])->assertSessionHasNoErrors();
        $attend($this->mathTeacher, $this->english, [true])->assertForbidden();
        $attend($this->admin, $this->english, [false])->assertSessionHasErrors('attendance');   // has a mark

        $this->actingAs($this->admin)->get("/exam/summary?exam={$exam->id}")->assertOk()->assertInertia(function ($page) {
            $props = $page->toArray()['props'];
            $this->assertSame([3, 1], [$props['overall'][0]['present'], $props['overall'][0]['absent']]);
            $math = collect($props['detail'][0]['subjects'])->firstWhere('subject_id', $this->math);
            $this->assertSame([3, 2, 1, 0], [$math['expected'], $math['present'], $math['absent'], $math['missing']]);
        });
        $this->actingAs($this->mathTeacher)->get("/exam/summary?exam={$exam->id}&class={$this->class->id}&subject={$this->math}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('overall', null)->has('sheet.students', 3));
    }

    // ------------------------------------------------------------------ every screen

    public function test_every_screen_and_document_opens_for_the_admin_and_not_for_a_cashier(): void
    {
        $exam = $this->exam();
        $this->fill($exam);
        $q = "?exam={$exam->id}&class={$this->class->id}";
        $cashier = $this->makeUser(User::ROLE_CASHIER);
        $urls = ["/exam/create{$q}", '/exam/list', "/exam/admit-cards{$q}", "/exam/seat-plan{$q}", "/exam/summary{$q}", "/exam/marks/entry{$q}&subject={$this->math}", "/exam/marks/class-entry{$q}", "/exam/marks/blank-sheet{$q}",
            "/exam/results/exam-wise{$q}", "/exam/results/class-wise{$q}", "/exam/results/reports{$q}", '/exam/results/student?search=Kid', "/exam/results/student?student={$this->kids[0]->id}", "/exam/results/import{$q}", "/exam/results/export{$q}",
            "/exam/print/blank-sheet{$q}", "/exam/print/tabulation{$q}", "/exam/print/marksheets{$q}", "/exam/print/report{$q}&type=merit", "/exam/print/summary{$q}"];

        foreach ($urls as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
            $this->actingAs($cashier)->get($url)->assertForbidden();
        }

        auth()->logout();
        $this->get('/exam/list')->assertRedirect('/login');
    }

    public function test_first_and_second_papers_make_one_subject_of_the_result(): void
    {
        $class = $this->makeClass('Class 9', 'A', attrs: ['subjects' => ['Bangla 1st Paper', 'Bangla 2nd Paper', 'Math']]);
        $amina = $this->makeStudent($class, 'Amina');
        $babul = $this->makeStudent($class, 'Babul');
        $exam = $this->giveMarks($amina, 'Bangla 1st Paper', 90, 'Test Exam');
        // 20 alone would fail, together with 90 it is 55 percent
        $this->giveMarks($babul, 'Bangla 1st Paper', 90, 'Test Exam');
        $this->giveMarks($amina, 'Bangla 2nd Paper', 70, 'Test Exam');
        $this->giveMarks($babul, 'Bangla 2nd Paper', 20, 'Test Exam');
        $this->giveMarks($amina, 'Math', 65, 'Test Exam');
        $this->giveMarks($babul, 'Math', 65, 'Test Exam');

        $result = app(Results::class)->compute($exam, $class);
        $rows = collect($result['rows'])->keyBy('name');

        $this->assertSame(['Bangla', 'Math'], array_column($result['subjects'], 'name'));
        $cell = array_values($rows['Amina']['cells'])[0];
        $this->assertEquals([200, 160, 'A+'], [$cell['full'], $cell['mark'], $cell['grade']]);
        $this->assertEquals(4.25, $rows['Amina']['gpa']);          // (5 + 3.5) / 2
        $this->assertEquals('Passed', $rows['Babul']['status']);
        $this->assertEquals(3.25, $rows['Babul']['gpa']);          // (3 + 3.5) / 2
        $this->assertEquals(175, $rows['Babul']['total']);
    }

    public function test_other_exams_add_their_percentage_to_the_final_result(): void
    {
        $class = $this->makeClass('Class 8', 'A', attrs: ['subjects' => ['Math', 'English']]);
        $amina = $this->makeStudent($class, 'Amina');
        $babul = $this->makeStudent($class, 'Babul');
        $half = $this->giveMarks($amina, 'Math', 40, 'Half Yearly');
        $this->giveMarks($babul, 'Math', 100, 'Half Yearly');
        $final = $this->giveMarks($amina, 'Math', 80, 'Annual');
        $this->giveMarks($babul, 'Math', 70, 'Annual');
        $this->giveMarks($amina, 'English', 60, 'Annual');
        $this->giveMarks($babul, 'English', 60, 'Annual');

        $by = fn () => collect(app(Results::class)->compute($final->fresh(), $class)['rows'])->keyBy('name');

        // the final alone: Amina is ahead
        $this->assertSame([1, 2], [$by()['Amina']['position'], $by()['Babul']['position']]);

        $payload = ['name' => 'Annual', 'weight' => 0, 'is_final' => true, 'class_ids' => [$class->id]];
        $this->actingAs($this->admin)->put("/exam/{$final->id}", $payload + ['shares' => [['exam' => $half->id, 'percent' => 100]]])->assertSessionHasErrors();
        $this->put("/exam/{$final->id}", $payload + ['shares' => [['exam' => $half->id, 'percent' => 30]]])->assertSessionHasNoErrors();

        $rows = $by();
        $math = fn (string $n) => array_values(array_filter($rows[$n]['cells'], fn ($c) => $c['subject'] === 'Math'))[0]['mark'];
        $this->assertEquals(68, $math('Amina'));          // 70% of 80 + 30% of 40
        $this->assertEquals(79, $math('Babul'));          // 70% of 70 + 30% of 100
        $this->assertSame([2, 1], [$rows['Amina']['position'], $rows['Babul']['position']]);
        // English had no half-yearly paper: the final counts in full
        $this->assertEquals(128, $rows['Amina']['total']);
    }

    public function test_pass_marks_may_change_after_marks_are_entered_but_full_marks_may_not(): void
    {
        $exam = $this->exam();
        $cq = ExamComponentType::where('code', 'CQ')->value('id');
        $put = fn (int $full, int $pass) => $this->actingAs($this->admin)->put("/exam/{$exam->id}/config", ['class_id' => $this->class->id,
            'subjects' => [['id' => $this->math, 'parts' => [['component' => $cq, 'full' => $full, 'pass' => $pass]]]]]);

        $put(70, 23)->assertSessionHasNoErrors();
        \App\Models\ExamMark::create(['exam_id' => $exam->id, 'class_id' => $this->class->id, 'student_id' => $this->kids[0]->id, 'subject_id' => $this->math, 'component_type_id' => $cq, 'marks' => 50]);

        $put(70, 0)->assertSessionHasNoErrors();
        $this->assertEquals(0, DB::table('exam_papers')->where('exam_id', $exam->id)->value('pass_marks'));
        $put(100, 0)->assertSessionHasErrors();
    }

    public function test_pass_marks_set_once_apply_to_every_exam_but_not_to_class_tests(): void
    {
        $half = $this->exam();
        $post = fn (string $name, array $over = []) => $this->actingAs($this->admin)->post('/exam', $this->payload(['name' => $name] + $over))->assertSessionHasNoErrors();
        $post('Annual', ['is_final' => true]);
        $post('Class Test 1', ['is_class_test' => true]);
        $annual = Exam::where('name', 'Annual')->firstOrFail();
        $test = Exam::where('name', 'Class Test 1')->firstOrFail();
        [$cq, $mcq] = [ExamComponentType::where('code', 'CQ')->value('id'), ExamComponentType::where('code', 'MCQ')->value('id')];
        $parts = fn (Exam $e) => DB::table('exam_papers')->where('exam_id', $e->id)->where('subject_id', $this->math)->orderBy('component_type_id')->pluck('pass_marks')->map(fn ($v) => (int) $v)->all();

        $this->put("/exam/{$half->id}/config", ['class_id' => $this->class->id, 'all_exams' => true,
            'subjects' => [['id' => $this->math, 'parts' => [['component' => $cq, 'full' => 70, 'pass' => 23], ['component' => $mcq, 'full' => 30, 'pass' => 10]]]]])->assertSessionHasNoErrors();

        $this->assertSame([23, 10], $parts($half));
        $this->assertSame([23, 10], $parts($annual));
        $this->assertSame([], $parts($test));

        // an exam made later starts with the same marks
        $post('Second Term');
        $this->assertSame([23, 10], $parts(Exam::where('name', 'Second Term')->firstOrFail()));

        // a class test cannot be added to a result
        $this->put("/exam/{$annual->id}", ['name' => 'Annual', 'weight' => 0, 'is_final' => true, 'class_ids' => [$this->class->id], 'shares' => [['exam' => $test->id, 'percent' => 20]]])->assertSessionHasErrors();
    }

    public function test_mark_parts_are_offered_in_order_and_one_may_be_typed_by_name(): void
    {
        $this->assertSame(['CQ', 'MCQ', 'Practical', 'Viva'], ExamComponentType::where('is_active', true)->orderBy('sort_order')->pluck('name')->all());

        $exam = $this->exam();
        $save = fn (array $part) => $this->actingAs($this->admin)->put("/exam/{$exam->id}/config", ['class_id' => $this->class->id,
            'subjects' => [['id' => $this->math, 'parts' => [$part + ['full' => 20, 'pass' => 7]]]]]);

        $save(['name' => 'Assignment'])->assertSessionHasNoErrors();
        $id = ExamComponentType::where('name', 'Assignment')->value('id');
        $this->assertSame($id, (int) DB::table('exam_papers')->where('exam_id', $exam->id)->value('component_type_id'));

        // typed again, it is the same part
        $save(['name' => 'assignment'])->assertSessionHasNoErrors();
        $this->assertSame(1, ExamComponentType::where('name', 'Assignment')->count());
        $save(['name' => ' '])->assertSessionHasErrors();
    }
}
