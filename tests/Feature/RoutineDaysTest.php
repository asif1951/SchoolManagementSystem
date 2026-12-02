<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\RoutinePeriod;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\RoutineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

/** Daily routine and Off days: the routine by date follows weekly off days and calendar off dates. */
class RoutineDaysTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private RoutineService $svc;
    private User $admin;
    private User $teacher;
    private SchoolClass $a;
    private SchoolClass $b;
    private RoutinePeriod $p1;

    // 2027-01-04 is a Monday, 2027-01-08 a Friday
    private const MON = '2027-01-04';
    private const TUE = '2027-01-05';
    private const FRI = '2027-01-08';

    protected function setUp(): void
    {
        parent::setUp();

        $this->svc = app(RoutineService::class);
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        $this->teacher = $this->makeUser(User::ROLE_TEACHER);
        $this->a = $this->makeClass('Class 6', 'A', 2027, ['subjects' => ['Math', 'English']]);
        $this->b = $this->makeClass('Class 6', 'B', 2027, ['subjects' => ['Math', 'English']]);
        $this->a->assignSubjectTeacher('Math', $this->teacher);

        $this->p1 = RoutinePeriod::create(['name' => '1st', 'starts_at' => '10:00', 'ends_at' => '10:40', 'sort_order' => 1]);
        RoutinePeriod::create(['name' => 'Break', 'starts_at' => '10:40', 'ends_at' => '11:00', 'is_break' => true, 'sort_order' => 2]);
        $this->svc->setWorkingDays([6, 0, 1, 2, 3, 4]);           // Friday off

        $this->svc->setCell($this->a, 1, $this->p1->id, 'Math', null, $this->teacher->employeeId());     // Monday, 1st period
        $this->svc->publish($this->a, $this->admin);
    }

    private function daily(string $qs, ?User $as = null): array
    {
        return $this->actingAs($as ?? $this->admin)->get('/routine/daily?session=2027&' . $qs)->assertOk()->viewData('page')['props'];
    }

    private function row(array $props, string $date, SchoolClass $class): ?array
    {
        return collect($props['rows']['data'])->first(fn ($r) => $r['date'] === $date && $r['class_id'] === $class->id);
    }

    public function test_the_daily_routine_shows_the_published_periods_and_skips_the_weekly_off_day(): void
    {
        $p = $this->daily('from=' . self::MON . '&to=' . self::FRI . '&class_id=' . $this->a->id);

        $mon = $this->row($p, self::MON, $this->a);
        $this->assertTrue($mon['working']);
        $this->assertSame('Math', $mon['periods'][0]['subject']);
        $this->assertTrue($mon['periods'][1]['is_break']);

        $fri = $this->row($p, self::FRI, $this->a);
        $this->assertFalse($fri['working']);
        $this->assertSame('Weekly off day', $fri['reason']);
        $this->assertSame([], $fri['periods']);
        $this->assertSame(['all' => 5, 'working' => 4, 'off' => 1], $p['counts']);
    }

    public function test_an_off_day_added_for_one_class_changes_only_that_classs_routine_at_once(): void
    {
        $this->actingAs($this->admin)->post('/routine/off-days', [
            'type' => 'holiday', 'title' => 'Sports day off', 'starts_on' => self::TUE, 'audience' => 'classes', 'class_ids' => [$this->a->id],
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');

        $p = $this->daily('from=' . self::TUE . '&to=' . self::TUE);
        $this->assertFalse($this->row($p, self::TUE, $this->a)['working']);
        $this->assertSame('Sports day off', $this->row($p, self::TUE, $this->a)['reason']);
        $this->assertTrue($this->row($p, self::TUE, $this->b)['working']);

        // and it is an ordinary calendar entry, so attendance and the teaching plan follow it too
        $this->assertDatabaseHas('calendar_events', ['title' => 'Sports day off', 'off' => true, 'audience' => 'classes']);
    }

    public function test_a_make_up_day_opens_a_weekly_off_day_with_the_chosen_weekdays_routine(): void
    {
        $this->actingAs($this->admin)->post('/routine/off-days', [
            'type' => 'makeup', 'title' => 'Extra school day', 'starts_on' => self::FRI, 'audience' => 'all', 'follows_day' => 1,
        ])->assertSessionHasNoErrors();

        $fri = $this->row($this->daily('from=' . self::FRI . '&to=' . self::FRI . '&class_id=' . $this->a->id), self::FRI, $this->a);
        $this->assertTrue($fri['working']);
        $this->assertSame('Monday', $fri['follows']);
        $this->assertSame('Math', $fri['periods'][0]['subject']);
    }

    public function test_status_filter_and_pages_come_from_the_server(): void
    {
        // 2 classes x 14 days = 28 rows, 4 of them Fridays
        $all = $this->daily('from=2027-01-02&to=2027-01-15');
        $this->assertSame(28, $all['rows']['total']);
        $this->assertCount(10, $all['rows']['data']);
        $this->assertSame(3, $all['rows']['last_page']);
        $this->assertCount(8, $this->daily('from=2027-01-02&to=2027-01-15&page=3')['rows']['data']);

        $off = $this->daily('from=2027-01-02&to=2027-01-15&status=off');
        $this->assertSame(4, $off['rows']['total']);
        $this->assertTrue(collect($off['rows']['data'])->every(fn ($r) => ! $r['working']));
        $this->assertStringContainsString('status=off', $off['rows']['links'][2]['url'] ?? $off['rows']['first_page_url']);
    }

    public function test_a_long_range_is_shortened_and_a_bad_date_is_ignored(): void
    {
        $p = $this->daily('from=2027-01-01&to=2027-12-31&class_id=' . $this->a->id);
        $this->assertTrue($p['clipped']);
        $this->assertSame(62, $p['rows']['total']);

        $this->daily('from=not-a-date&to=2027-02-30');      // falls back, no error
    }

    public function test_the_off_days_list_filters_and_pages_on_the_server(): void
    {
        for ($i = 1; $i <= 17; $i++) {
            CalendarEvent::create(['type' => 'holiday', 'title' => "Holiday {$i}", 'starts_on' => sprintf('2027-02-%02d', $i), 'ends_on' => sprintf('2027-02-%02d', $i), 'off' => true]);
        }
        CalendarEvent::create(['type' => 'event', 'title' => 'Prize giving', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-01', 'off' => false]);     // not an off day
        CalendarEvent::create(['type' => 'holiday', 'title' => 'Last year', 'starts_on' => '2026-02-01', 'ends_on' => '2026-02-01', 'off' => true]);
        CalendarEvent::create(['type' => 'holiday', 'title' => 'Victory Day', 'starts_on' => '2020-12-16', 'ends_on' => '2020-12-16', 'off' => true, 'repeat' => 'english']);

        $get = fn (string $qs) => $this->actingAs($this->admin)->get("/routine/off-days?year=2027&{$qs}")->assertOk()->viewData('page')['props']['rows'];

        $page = $get('');
        $this->assertSame(18, $page['total']);                          // 17 + the yearly one, not the event or last year's
        $this->assertCount(15, $page['data']);
        $this->assertSame('2027-02-01', $page['data'][0]['starts_on']);    // in date order

        $victory = collect($get('q=Victory')['data'])->sole();
        $this->assertSame('2027-12-16', $victory['starts_on']);           // a yearly entry shows this year's date
        $this->assertSame(1, $get('q=Holiday+12')['total']);
        $this->assertSame(0, $get('type=makeup')['total']);
    }

    public function test_the_class_filter_keeps_whole_school_entries_and_that_classs_own(): void
    {
        $this->actingAs($this->admin)->post('/routine/off-days', ['type' => 'holiday', 'title' => 'Whole school', 'starts_on' => '2027-02-01', 'audience' => 'all']);
        $this->actingAs($this->admin)->post('/routine/off-days', ['type' => 'holiday', 'title' => 'Only A', 'starts_on' => '2027-02-02', 'audience' => 'classes', 'class_ids' => [$this->a->id]]);
        $this->actingAs($this->admin)->post('/routine/off-days', ['type' => 'holiday', 'title' => 'Only B', 'starts_on' => '2027-02-03', 'audience' => 'classes', 'class_ids' => [$this->b->id]]);

        $titles = collect($this->actingAs($this->admin)->get("/routine/off-days?year=2027&class_id={$this->a->id}")->viewData('page')['props']['rows']['data'])->pluck('title')->all();
        $this->assertSame(['Whole school', 'Only A'], $titles);
    }

    public function test_editing_and_deleting_an_off_day(): void
    {
        $this->actingAs($this->admin)->post('/routine/off-days', ['type' => 'holiday', 'title' => 'Flood', 'starts_on' => self::TUE, 'audience' => 'all']);
        $event = CalendarEvent::where('title', 'Flood')->sole();

        $this->actingAs($this->admin)->put("/routine/off-days/{$event->id}", ['type' => 'closure', 'title' => 'Flood closure', 'starts_on' => self::TUE, 'ends_on' => '2027-01-06', 'audience' => 'all'])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, '2 days'));
        $this->assertFalse($this->row($this->daily('from=2027-01-06&to=2027-01-06&class_id=' . $this->b->id), '2027-01-06', $this->b)['working']);

        $this->actingAs($this->admin)->delete("/routine/off-days/{$event->id}")->assertSessionHas('success');
        $this->assertDatabaseMissing('calendar_events', ['id' => $event->id]);
        $this->assertTrue($this->row($this->daily('from=2027-01-06&to=2027-01-06&class_id=' . $this->b->id), '2027-01-06', $this->b)['working']);
    }

    public function test_editing_a_yearly_off_day_keeps_the_year_the_series_starts(): void
    {
        $event = CalendarEvent::create(['type' => 'holiday', 'title' => 'Victory Day', 'starts_on' => '2020-12-16', 'ends_on' => '2020-12-16', 'off' => true, 'repeat' => 'english']);

        // the form holds this year's date; the day moves by one, the series still starts in 2020
        $this->actingAs($this->admin)->put("/routine/off-days/{$event->id}", ['type' => 'holiday', 'title' => 'Victory Day', 'starts_on' => '2027-12-17', 'audience' => 'all', 'repeat' => 'english'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('2020-12-17', $event->fresh()->starts_on->toDateString());
    }

    public function test_entries_this_screen_does_not_own_cannot_be_changed_from_it(): void
    {
        $event = CalendarEvent::create(['type' => 'event', 'title' => 'Prize giving', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-01']);

        $this->actingAs($this->admin)->delete("/routine/off-days/{$event->id}")->assertNotFound();
        $this->actingAs($this->admin)->put("/routine/off-days/{$event->id}", ['type' => 'holiday', 'title' => 'x', 'starts_on' => '2027-03-01', 'audience' => 'all'])->assertNotFound();
        $this->actingAs($this->admin)->post('/routine/off-days', ['type' => 'event', 'title' => 'x', 'starts_on' => '2027-03-01', 'audience' => 'all'])->assertSessionHasErrors('type');
    }

    public function test_weekly_off_days_are_saved_and_at_least_one_school_day_must_stay(): void
    {
        $this->actingAs($this->admin)->put('/routine/off-days/weekly', ['off' => [5, 6]])->assertSessionHas('success', 'Weekly off days saved: Friday, Saturday.');
        $this->assertSame([0, 1, 2, 3, 4], $this->svc->workingDays());

        $this->actingAs($this->admin)->put('/routine/off-days/weekly', ['off' => [0, 1, 2, 3, 4, 5, 6]])->assertSessionHasErrors();
        $this->assertSame([0, 1, 2, 3, 4], $this->svc->workingDays());
    }

    public function test_a_teacher_sees_both_pages_but_cannot_change_off_days(): void
    {
        $this->actingAs($this->teacher)->get('/routine/daily')->assertOk()->assertInertia(fn ($p) => $p->component('Routine/Daily')->where('can.manage', false));
        $this->actingAs($this->teacher)->get('/routine/off-days')->assertOk()->assertInertia(fn ($p) => $p->component('Routine/OffDays')->where('can.manage', false));

        $this->actingAs($this->teacher)->post('/routine/off-days', ['type' => 'holiday', 'title' => 'x', 'starts_on' => self::TUE, 'audience' => 'all'])->assertForbidden();
        $this->actingAs($this->teacher)->put('/routine/off-days/weekly', ['off' => [5]])->assertForbidden();
        $this->assertSame(0, CalendarEvent::count());
    }

    public function test_reading_the_daily_routine_writes_nothing(): void
    {
        $before = \Illuminate\Support\Facades\DB::table('class_routines')->count();
        $this->daily('from=' . self::MON . '&to=' . self::MON);           // class B has no routine yet
        $this->assertSame($before, \Illuminate\Support\Facades\DB::table('class_routines')->count());
    }

    public function test_class_wise_keeps_each_classs_dates_together(): void
    {
        $p = $this->daily("from=" . self::MON . "&to=" . self::TUE . "&by=class");
        $this->assertSame([$this->a->id, $this->a->id, $this->b->id, $this->b->id], array_column($p["rows"]["data"], "class_id"));
        $this->assertSame("class", $p["filters"]["by"]);

        $byDate = $this->daily("from=" . self::MON . "&to=" . self::TUE);
        $this->assertSame([self::MON, self::MON, self::TUE, self::TUE], array_column($byDate["rows"]["data"], "date"));
    }

    public function test_the_print_puts_each_class_on_its_own_page_with_its_periods_and_off_days(): void
    {
        $html = $this->actingAs($this->admin)->get("/routine/daily/print?session=2027&from=" . self::MON . "&to=" . self::FRI)->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, "<div class=\"sheet\">"));
        $this->assertStringContainsString("Math", $html);
        $this->assertStringContainsString("Off · Weekly off day", $html);
        $this->assertStringContainsString("No routine has been published for this class yet", $html);    // class B

        $one = $this->actingAs($this->teacher)->get("/routine/daily/print?session=2027&from=" . self::MON . "&to=" . self::MON . "&class_id=" . $this->a->id)->assertOk()->getContent();
        $this->assertSame(1, substr_count($one, "<div class=\"sheet\">"));
        $this->assertStringContainsString($this->a->full_label, $one);
    }
}
