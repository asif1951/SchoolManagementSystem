<?php

namespace Tests\Feature;

use App\Models\BookListItem;
use App\Models\CalendarEvent;
use App\Models\Exam;
use App\Models\Hr\Employee;
use App\Models\User;
use App\Services\AcademicCalendar;
use App\Services\RoutineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesTeachingData;
use Tests\TestCase;

/** The pages of the website's Academic menu. */
class AcademicPagesTest extends TestCase
{
    use MakesTeachingData, RefreshDatabase;

    public function test_every_page_opens_while_the_school_has_nothing_to_show(): void
    {
        foreach (['class-schedule' => 'PublicSchedule', 'academic-calendar' => 'PublicCalendar', 'holiday-list' => 'PublicHolidays', 'syllabus' => 'PublicSyllabus',
            'former-teachers' => 'PublicFormerTeachers', 'book-list' => 'PublicBookList', 'academic-rules' => 'PublicDocuments', 'leave-information' => 'PublicDocuments'] as $address => $component) {
            $this->get("/{$address}")->assertOk()->assertInertia(fn ($p) => $p->component($component));
        }
    }

    public function test_the_class_schedule_shows_only_the_published_routine(): void
    {
        $this->setUpTeaching();
        $this->routineOn($this->class, 'Mathematics', $this->teacher, [0]);
        $this->get('/class-schedule')->assertInertia(fn ($p) => $p->where('routine', null)->has('classes', 0));

        app(RoutineService::class)->publish($this->class, $this->admin);
        $this->routineOn($this->class, 'English', $this->other, [1]);      // a change not published yet
        $period = app(RoutineService::class)->periodsForClass($this->class)->first()->id;

        $this->get('/class-schedule')->assertInertia(fn ($p) => $p->has('classes', 1)->has('routine.cells', 1)
            ->where("routine.cells.0-{$period}.subject", 'Mathematics')->where("routine.cells.0-{$period}.teacher", 'Karim Sir'));
        $this->get('/class-schedule?class=999999&year=1900')->assertOk()->assertInertia(fn ($p) => $p->where('filters.class', $this->class->id));
    }

    public function test_the_calendar_and_holidays_hide_what_is_not_public(): void
    {
        $year = substr(AcademicCalendar::today(), 0, 4);
        $event = fn (array $d) => CalendarEvent::create($d + ['type' => 'holiday', 'starts_on' => "{$year}-03-26", 'ends_on' => "{$year}-03-26", 'audience' => 'all', 'off' => true, 'repeat' => 'none']);
        $event(['title' => 'Independence Day', 'note' => 'office only']);
        $event(['title' => 'Teachers rest', 'audience' => 'teachers']);
        $event(['title' => 'Sports day', 'type' => 'event', 'off' => false]);
        $exam = Exam::create(['academic_year' => $year, 'name' => 'Secret exam', 'status' => 'draft']);
        $event(['title' => 'Secret exam', 'type' => 'exam', 'off' => false, 'exam_id' => $exam->id]);

        $this->get("/academic-calendar?month={$year}-03")->assertOk()->assertDontSee('Teachers rest')->assertDontSee('Secret exam')->assertDontSee('office only')
            ->assertInertia(fn ($p) => $p->has('events', 2)->where('closed_dates', fn ($d) => collect($d)->contains("{$year}-03-26")));
        Exam::whereKey($exam->id)->update(['status' => 'open']);
        $this->app->forgetInstance(AcademicCalendar::class);
        $this->get("/academic-calendar?month={$year}-03")->assertInertia(fn ($p) => $p->has('events', 3));

        $this->get('/holiday-list')->assertInertia(fn ($p) => $p->where('rows.total', 1)->where('rows.data.0.title', 'Independence Day')->where('rows.data.0.days', 1));
        $this->get('/holiday-list?search=eid')->assertInertia(fn ($p) => $p->where('rows.total', 0));
        // nonsense in the address falls back to the running month and year
        $this->get('/academic-calendar?month=9999-99')->assertInertia(fn ($p) => $p->where('filters.month', substr(AcademicCalendar::today(), 0, 7)));
        $this->get('/holiday-list?year=1&page=99')->assertInertia(fn ($p) => $p->where('filters.year', $year)->where('rows.total', 1));
    }

    public function test_a_long_list_is_sent_whole_only_for_its_pdf(): void
    {
        $year = (string) now('Asia/Dhaka')->year;
        foreach (range(1, 35) as $i) {
            BookListItem::create(['academic_year' => $year, 'class_name' => 'Class 6', 'title' => "Book {$i}", 'published' => $i !== 35]);
        }
        foreach (range(1, 25) as $i) {
            CalendarEvent::create(['type' => 'holiday', 'title' => "Holiday {$i}", 'starts_on' => "{$year}-05-" . sprintf('%02d', $i), 'ends_on' => "{$year}-05-" . sprintf('%02d', $i), 'audience' => $i === 25 ? 'teachers' : 'all', 'off' => true, 'repeat' => 'none']);
        }

        foreach (['/book-list' => 30, '/holiday-list' => 20] as $url => $perPage) {
            $total = $url === '/book-list' ? 34 : 24;
            $this->get($url)->assertInertia(fn ($p) => $p->has('rows.data', $perPage)->where('rows.total', $total)->missing('all')
                ->reloadOnly('all', fn ($r) => $r->has('all', $total)));
        }
        $this->get('/book-list?search=Book 34')->assertInertia(fn ($p) => $p->reloadOnly('all', fn ($r) => $r->has('all', 1)));
    }

    public function test_the_syllabus_comes_from_the_syllabus_master(): void
    {
        $this->setUpTeaching();
        $this->syllabus();

        $this->get('/syllabus')->assertInertia(fn ($p) => $p->where('filters.class', 'Class 6')->where('filters.subject', $this->math->id)
            ->has('chapters', 3)->where('chapters.0.name', 'Numbers')->has('chapters.0.topics', 2)->missing('chapters.0.periods'));
        $this->get('/syllabus?class=Nope&subject=0')->assertOk()->assertInertia(fn ($p) => $p->has('chapters', 3));
    }

    public function test_former_teachers_are_the_old_teachers_of_hr_without_private_details(): void
    {
        $make = fn (array $d) => Employee::create($d + ['kind' => 'teacher', 'status' => 'retired', 'show_on_website' => true, 'joining_date' => '2001-01-01', 'left_on' => '2020-06-30', 'phone' => '01700000000']);
        $make(['name_en' => 'Old Sir']);
        $make(['name_en' => 'Hidden Sir', 'show_on_website' => false]);
        $make(['name_en' => 'Current Sir', 'status' => 'active']);
        $make(['name_en' => 'Old Clerk', 'kind' => 'staff']);

        $this->get('/former-teachers')->assertDontSee('01700000000')->assertDontSee('retired')->assertInertia(fn ($p) => $p->where('rows.total', 1)
            ->where('rows.data.0.name', 'Old Sir')->where('rows.data.0.from_year', '2001')->where('rows.data.0.to_year', '2020'));
        $this->get('/former-teachers?search=zzz')->assertInertia(fn ($p) => $p->where('rows.total', 0));
    }

    public function test_the_book_list_is_managed_from_the_admin_panel(): void
    {
        $admin = $this->makeUser(User::ROLE_ADMIN);
        $url = '/website-management/book-list';
        $year = (string) now('Asia/Dhaka')->year;
        $data = ['academic_year' => $year, 'class_name' => 'Class 6', 'published' => true];

        $this->actingAs($admin)->get($url)->assertOk();
        $this->actingAs($admin)->post($url, $data + ['books' => [['title' => '', 'subject' => 'Bangla']]])->assertSessionHasErrors('books.0.title');
        $this->assertSame(0, BookListItem::count());
        $this->actingAs($admin)->post($url, $data + ['books' => [['title' => 'Charupath', 'subject' => 'Bangla', 'author' => null], ['title' => 'Mathematics']]])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->actingAs($admin)->post($url, ['published' => false, 'class_name' => 'Class 7'] + $data + ['books' => [['title' => 'Draft book']]])->assertSessionHasNoErrors();

        $this->get('/book-list')->assertInertia(fn ($p) => $p->where('rows.total', 2)->has('classes', 1));
        $this->get('/book-list?search=bangla')->assertInertia(fn ($p) => $p->where('rows.total', 1)->where('rows.data.0.title', 'Charupath'));
        $this->actingAs($admin)->get("{$url}?status=draft&class=Class 7&year={$year}")->assertInertia(fn ($p) => $p->where('rows.total', 1));

        $book = BookListItem::where('title', 'Mathematics')->firstOrFail();
        $this->actingAs($admin)->put("{$url}/{$book->id}", ['published' => false] + $data + ['title' => 'Maths'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->get('/book-list')->assertInertia(fn ($p) => $p->where('rows.total', 1));
        $this->actingAs($admin)->delete("{$url}/{$book->id}")->assertSessionHas('success');
        $this->assertModelMissing($book);

        $teacher = $this->makeUser(User::ROLE_TEACHER);
        $this->actingAs($teacher)->get($url)->assertForbidden();
        $this->actingAs($teacher)->post($url, [])->assertForbidden();
    }
}
