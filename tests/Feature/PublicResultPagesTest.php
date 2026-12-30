<?php

namespace Tests\Feature;

use App\Models\ClassTest;
use App\Models\Exam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesTeachingData;
use Tests\TestCase;

/** The Result menu of the website: academic record, class tests, and the pages ready for a crowd. */
class PublicResultPagesTest extends TestCase
{
    use RefreshDatabase, MakesTeachingData;

    private array $kids;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-15 08:00:00');
        $this->setUpTeaching();
        foreach (['Amina', 'Babul', 'Chitra'] as $i => $name) {
            $this->kids[] = $this->makeStudent($this->class, $name, ['roll_number' => (string) ($i + 1), 'date_of_birth' => '2015-01-0' . ($i + 1)]);
        }
    }

    private function ask(string $page, int $kid = 0, array $more = [])
    {
        return $this->postJson("/{$page}/fetch", $more + ['student_id' => $this->kids[$kid]->student_id, 'date_of_birth' => '2015-01-0' . ($kid + 1)]);
    }

    private function classTest(string $title, array $marks): ClassTest
    {
        $test = ClassTest::create(['class_id' => $this->class->id, 'subject_id' => $this->math->id, 'teacher_id' => $this->teacher->employeeId(), 'title' => $title, 'date' => '2026-03-10', 'full_marks' => 20]);
        foreach ($marks as $i => $mark) {
            DB::table('class_test_marks')->insert(['class_test_id' => $test->id, 'student_id' => $this->kids[$i]->id, 'marks' => $mark, 'absent' => $mark === null]);
        }

        return $test;
    }

    private function examResult(string $name, bool $published, float $gpa): Exam
    {
        $exam = Exam::create(['name' => $name, 'academic_year' => '2026', 'status' => 'open']);
        DB::table('exam_classes')->insert(['exam_id' => $exam->id, 'class_id' => $this->class->id, 'published_at' => $published ? now() : null]);
        DB::table('exam_results')->insert(['exam_id' => $exam->id, 'class_id' => $this->class->id, 'student_id' => $this->kids[0]->id, 'total' => 80, 'full_marks' => 100, 'percent' => 80, 'gpa' => $gpa, 'grade' => 'A+', 'status' => 'Passed', 'position' => 1,
            'data' => json_encode(['cells' => [['subject' => 'Mathematics', 'full' => 100, 'mark' => 80, 'grade' => 'A+', 'point' => 5, 'absent' => false, 'optional' => false]]])]);

        return $exam;
    }

    public function test_a_class_test_is_seen_only_after_its_teacher_publishes_it(): void
    {
        $test = $this->classTest('Class Test 1', [15, 18, null]);
        $this->ask('class-test-result')->assertNotFound();

        $this->actingAs($this->other)->put(route('class-tests.publish', $test->id), ['published' => true])->assertForbidden();
        $this->actingAs($this->teacher)->put(route('class-tests.publish', $test->id), ['published' => true])->assertSessionHas('success');
        $this->get(route('class-tests', ['website' => 'yes']))->assertInertia(fn ($p) => $p->where('rows.total', 1)->where('rows.data.0.published', true));
        $this->get(route('class-tests', ['website' => 'no']))->assertInertia(fn ($p) => $p->where('rows.total', 0));
        auth()->logout();

        $this->ask('class-test-result')->assertOk()->assertJsonPath('student.name', 'Amina')->assertJsonPath('total', 1)
            ->assertJson(['tests' => [['title' => 'Class Test 1', 'subject' => 'Mathematics', 'mark' => 15, 'highest' => 18, 'position' => 2]]])
            ->assertDontSee('Babul')->assertDontSee('2015-01-01');
        $this->ask('class-test-result', 1)->assertJsonPath('tests.0.position', 1);
        $this->ask('class-test-result', 2)->assertJsonPath('tests.0.absent', true)->assertJsonPath('tests.0.position', null);

        $this->actingAs($this->teacher)->put(route('class-tests.publish', $test->id), ['published' => false]);
        $this->ask('class-test-result')->assertNotFound();
    }

    public function test_an_empty_class_test_cannot_be_published(): void
    {
        $test = $this->classTest('Class Test 1', []);
        $this->actingAs($this->teacher)->put(route('class-tests.publish', $test->id), ['published' => true])->assertSessionHas('error');
        $this->assertNull($test->fresh()->published_at);
    }

    public function test_class_tests_are_filtered_and_paged_on_the_server(): void
    {
        foreach (range(1, 17) as $n) {
            $this->classTest("Class Test {$n}", [10])->forceFill(['published_at' => now()])->save();
        }

        $this->ask('class-test-result')->assertJsonCount(15, 'tests')->assertJsonPath('pages', 2)->assertJsonPath('subjects.0.name', 'Mathematics');
        $this->ask('class-test-result', 0, ['page' => 2, 'subject' => $this->math->id])->assertJsonCount(2, 'tests')->assertJsonPath('subject', $this->math->id);
        // a subject or year the student has nothing in falls back
        $this->ask('class-test-result', 0, ['year' => '1999', 'subject' => 999999])->assertJsonPath('year', '2026')->assertJsonPath('subject', '')->assertJsonPath('total', 17);
    }

    public function test_the_academic_result_carries_every_published_exam_of_the_year(): void
    {
        $this->examResult('First Term', true, 5);
        $this->examResult('Final', false, 4);

        $this->ask('academic-result')->assertOk()->assertJsonCount(1, 'results')->assertJsonPath('results.0.student.exam', 'First Term')
            ->assertJsonPath('results.0.subjects.0.name', 'Mathematics')->assertJsonPath('years', ['2026']);
        $this->ask('academic-result', 1)->assertNotFound();
        $this->ask('academic-result', 0, ['date_of_birth' => '2014-01-01'])->assertNotFound();
        $this->ask('academic-result', 0, ['date_of_birth' => ''])->assertStatus(422);
        foreach (['academic-result' => 'academic', 'class-test-result' => 'class-test', 'result' => 'exam'] as $url => $page) {
            $this->get("/{$url}")->assertOk()->assertInertia(fn ($p) => $p->component('PublicResult')->where('page', $page));
        }
    }

    public function test_guessing_a_birth_date_is_stopped_but_a_crowd_with_right_details_is_not(): void
    {
        $exam = $this->examResult('First Term', true, 5);

        for ($i = 0; $i < 25; $i++) {
            $this->ask('result', 0, ['exam' => $exam->id])->assertOk();
        }
        for ($i = 0; $i < 15; $i++) {
            $this->ask('result', 1, ['exam' => $exam->id, 'date_of_birth' => '2010-01-01'])->assertNotFound();
        }
        $this->ask('result', 1, ['exam' => $exam->id])->assertStatus(429);
        $this->ask('result', 0, ['exam' => $exam->id])->assertOk();          // others behind the same address are not held up
    }

    public function test_an_answer_takes_few_queries_and_starts_no_session(): void
    {
        $exam = $this->examResult('First Term', true, 5);
        DB::enableQueryLog();
        $answer = $this->ask('result', 0, ['exam' => $exam->id])->assertOk();
        $this->assertCount(2, DB::getQueryLog());
        $this->assertSame([], $answer->headers->getCookies());
    }

    public function test_a_first_time_visitor_gets_a_ready_made_page_and_a_signed_in_one_never_does(): void
    {
        config(['cache.public_pages' => true]);
        $this->get('/result')->assertOk();                                  // makes the page
        DB::enableQueryLog();
        $page = $this->get('/result')->assertOk()->assertSee('PublicResult')->assertSee('name="csrf-token" content=""', false);
        $this->assertCount(0, DB::getQueryLog());
        $this->assertSame([], $page->headers->getCookies());

        // someone with a session goes the usual way, and what they see is not kept for others
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Private Admin']);
        $this->actingAs($admin)->withUnencryptedCookie(config('session.cookie'), 'x')->get('/result')->assertSee('Private Admin');
        $this->travel(31)->seconds();
        $this->flushSession();
        auth()->logout();
        $this->unencryptedCookies = [];
        $this->get('/result')->assertDontSee('Private Admin');

        // the other language and the website's other pages are pages of their own
        $this->withUnencryptedCookie('publicLang', 'bn')->get('/result')->assertOk();
        $this->unencryptedCookies = [];
        $this->get('/academic-result')->assertSee('academic');
    }

    public function test_result_pages_are_written_in_the_admin_panel(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $url = '/website-management/result-pages/board-exam-result';
        $this->actingAs($admin)->post($url, ['title' => 'SSC 2026', 'body' => 'All passed', 'published' => true])->assertSessionHas('success');
        $this->actingAs($admin)->get($url)->assertInertia(fn ($p) => $p->where('group', 'result')->has('kinds', 3)->where('rows.total', 1));
        $this->get('/board-exam-result')->assertInertia(fn ($p) => $p->where('rows.data.0.body', 'All passed'));
        $this->get('/scholarship-result')->assertInertia(fn ($p) => $p->where('rows.total', 0));
    }
}
