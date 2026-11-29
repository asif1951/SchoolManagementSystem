<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\Hr\Committee;
use App\Models\Hr\Employee;
use App\Models\Hr\HrOption;
use App\Models\Hr\Leave;
use App\Models\Hr\LeaveType;
use App\Models\Role;
use App\Models\User;
use App\Services\Hr\Balances;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class HrLeaveTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;
    private User $head;
    private Employee $teacher;
    private Employee $other;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // Monday, 2 March 2026
        Carbon::setTestNow('2026-03-02 10:00:00');
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        $this->head = $this->makeUser('head_teacher');
        $this->teacher = $this->person('Abdul Karim');
        $this->other = $this->person('Bina Das', ['gender' => 'Female']);
    }

    private function option(string $group, string $name): int
    {
        return HrOption::where('group', $group)->where('name', $name)->value('id');
    }

    private function person(string $name, array $over = []): Employee
    {
        return Employee::create($over + ['kind' => 'teacher', 'name_en' => $name, 'gender' => 'Male', 'phone' => '01712345678', 'designation_id' => $this->option('teacher_designation', 'Assistant Teacher'),
            'joining_date' => '2020-01-01', 'status' => 'active']);
    }

    private function type(string $name): LeaveType
    {
        return LeaveType::where('name_en', $name)->firstOrFail();
    }

    private function apply(array $over = [], ?User $by = null)
    {
        return $this->actingAs($by ?? $this->admin)->post('/hr/leave', $over + ['employee_id' => $this->teacher->id, 'leave_type_id' => $this->type('Casual Leave')->id,
            'starts_on' => '2026-03-08', 'ends_on' => '2026-03-14', 'half_day' => 0, 'reason' => 'Family matter']);
    }

    private function balance(Employee $e, string $type = 'Casual Leave', int $year = 2026): array
    {
        app(Balances::class)->ensure($year, collect([$e]));

        return app(Balances::class)->of([$e->id], $year)[$e->id][$this->type($type)->id];
    }

    public function test_the_default_types_exist_and_the_head_role_may_approve(): void
    {
        $this->assertSame(7, LeaveType::count());
        $this->assertSame('Female', $this->type('Maternity Leave')->gender);
        $this->assertFalse($this->type('Leave Without Pay')->is_paid);
        $this->assertTrue($this->head->canDo('hr.leave_approve'));
    }

    public function test_days_leave_out_weekly_off_days_and_calendar_holidays(): void
    {
        $working = count(app(\App\Services\AcademicCalendar::class)->workingDays('2026-03-08', '2026-03-14'));
        $this->assertLessThan(7, $working);                                            // the Friday at least
        CalendarEvent::create(['type' => 'holiday', 'title' => 'Holiday', 'starts_on' => '2026-03-09', 'ends_on' => '2026-03-09', 'audience' => 'all', 'off' => true]);

        $this->apply()->assertSessionHasNoErrors()->assertSessionHas('success');
        $leave = Leave::firstOrFail();

        $this->assertEquals($working - 1, $leave->days);
        $this->assertSame($working - 1, DB::table('employee_leave_days')->count());
        $this->assertDatabaseMissing('employee_leave_days', ['date' => '2026-03-09']);
        $this->assertDatabaseMissing('employee_leave_days', ['date' => '2026-03-13']);
        $this->assertSame(['pending', 'office', $this->admin->id], [$leave->status, $leave->source, $leave->applied_by]);

        $this->apply(['starts_on' => '2026-03-13', 'ends_on' => '2026-03-13'])->assertSessionHasErrors('starts_on');    // a Friday
        $this->apply(['starts_on' => '2026-03-10', 'ends_on' => '2026-03-10'])->assertSessionHasErrors('starts_on');    // overlaps
    }

    public function test_half_day_balance_and_eligibility_rules(): void
    {
        $this->apply(['half_day' => 1, 'ends_on' => null])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertEquals([0.5, '2026-03-08'], [Leave::first()->days, Leave::first()->ends_on->toDateString()]);

        $this->type('Casual Leave')->update(['days_per_year' => 3]);
        $this->apply(['starts_on' => '2026-03-15', 'ends_on' => '2026-03-19'])->assertSessionHasErrors('leave_type_id');           // more than is left
        $this->actingAs($this->admin)->getJson("/hr/leave/preview?employee_id={$this->teacher->id}&leave_type_id={$this->type('Casual Leave')->id}&starts_on=2026-03-15&ends_on=2026-03-19")
            ->assertOk()->assertJsonPath('balance.pending', 0.5)->assertJsonPath('problem', fn ($m) => str_contains($m, 'Not enough'));
        $this->apply(['starts_on' => '2026-03-15', 'ends_on' => '2026-03-16'])->assertSessionHasNoErrors()->assertSessionHas('success');
        // no limit for leave without pay
        $this->apply(['leave_type_id' => $this->type('Leave Without Pay')->id, 'starts_on' => '2026-04-01', 'ends_on' => '2026-06-30'])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->apply(['leave_type_id' => $this->type('Maternity Leave')->id, 'starts_on' => '2026-08-02', 'ends_on' => '2026-08-05'])->assertSessionHasErrors('leave_type_id');
        $this->apply(['leave_type_id' => $this->type('Medical Leave')->id, 'starts_on' => '2026-08-02', 'ends_on' => '2026-08-03'])->assertSessionHasErrors('document');
        $this->apply(['leave_type_id' => $this->type('Medical Leave')->id, 'starts_on' => '2026-08-02', 'ends_on' => '2026-08-03', 'document' => UploadedFile::fake()->create('m.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->actingAs($this->admin)->get('/hr/leave/' . Leave::latest('id')->value('id') . '/document')->assertOk();
    }

    public function test_the_substitute_must_be_another_teacher_who_is_there(): void
    {
        $this->apply(['substitute_id' => $this->teacher->id])->assertSessionHasErrors('substitute_id');
        $this->apply(['employee_id' => $this->other->id])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->apply(['substitute_id' => $this->other->id])->assertSessionHasErrors('substitute_id');
        $guard = $this->person('Guard', ['kind' => 'staff', 'designation_id' => $this->option('staff_designation', 'Guard')]);
        $this->apply(['employee_id' => $guard->id, 'substitute_id' => $this->teacher->id])->assertSessionHasErrors('substitute_id');
    }

    public function test_the_head_teacher_approves_and_only_pending_can_be_cancelled(): void
    {
        $this->apply();
        $leave = Leave::firstOrFail();
        $decide = fn (User $u, array $d) => $this->actingAs($u)->post("/hr/leave/{$leave->id}/decide", $d);
        $clerk = $this->clerk('hr.leave');

        $decide($clerk, ['status' => 'approved'])->assertForbidden();
        $decide($this->head, ['status' => 'rejected'])->assertSessionHasErrors('remarks');
        $decide($this->head, ['status' => 'approved', 'remarks' => 'Fine'])->assertSessionHas('success');
        $this->assertSame(['approved', $this->head->name], [$leave->fresh()->status, $leave->fresh()->approver]);
        $this->assertEquals($leave->days, $this->balance($this->teacher)['used']);
        $decide($this->head, ['status' => 'rejected', 'remarks' => 'No'])->assertSessionHasErrors('leave');
        $this->actingAs($this->admin)->post("/hr/leave/{$leave->id}/cancel")->assertSessionHasErrors('leave');

        $this->apply(['starts_on' => '2026-05-03', 'ends_on' => '2026-05-04']);
        $second = Leave::latest('id')->first();
        $this->actingAs($clerk)->post("/hr/leave/{$second->id}/cancel")->assertSessionHas('success');
        $this->assertSame('cancelled', $second->fresh()->status);
        $this->assertEquals(0, $this->balance($this->teacher)['pending']);
    }

    private function clerk(string ...$abilities): User
    {
        $slug = 'c_' . uniqid();
        Role::create(['slug' => $slug, 'name' => $slug, 'abilities' => $abilities, 'is_system' => false]);

        return $this->makeUser($slug);
    }

    public function test_approval_checks_the_calendar_and_balance_again(): void
    {
        $this->apply();
        $leave = Leave::firstOrFail();
        $before = $leave->days;
        CalendarEvent::create(['type' => 'closure', 'title' => 'Flood', 'starts_on' => '2026-03-10', 'ends_on' => '2026-03-10', 'audience' => 'all', 'off' => true]);
        $this->actingAs($this->head)->post("/hr/leave/{$leave->id}/decide", ['status' => 'approved'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertEquals($before - 1, $leave->fresh()->days);

        $this->apply(['starts_on' => '2026-04-05', 'ends_on' => '2026-04-06']);
        $next = Leave::latest('id')->first();
        $this->type('Casual Leave')->update(['days_per_year' => $before - 1]);
        $this->actingAs($this->head)->post("/hr/leave/{$next->id}/decide", ['status' => 'approved'])->assertSessionHasErrors('leave');
        $this->assertSame('pending', $next->fresh()->status);
    }

    public function test_the_head_teachers_leave_is_the_committee_presidents_decision(): void
    {
        $boss = $this->person('Head Sir', ['designation_id' => $this->option('teacher_designation', 'Head Teacher')]);
        $this->head->forceFill(['uid' => $boss->uid])->save();
        $this->apply(['employee_id' => $boss->id]);
        $leave = Leave::firstOrFail();
        $decide = fn (User $u) => $this->actingAs($u)->post("/hr/leave/{$leave->id}/decide", ['status' => 'approved']);

        $decide($this->head)->assertForbidden();                                        // nobody decides their own
        $decide($this->clerk('hr.leave_approve'))->assertForbidden();                   // not a head's matter
        $decide($this->admin)->assertSessionHasErrors('leave');                         // no committee yet

        $c = Committee::create(['type_id' => $this->option('committee_type', 'Managing Committee'), 'formed_on' => '2026-01-01', 'term_starts_on' => '2026-01-01', 'term_ends_on' => '2027-12-31', 'status' => 'active']);
        $c->members()->create(['name' => 'Md. Harun', 'position_id' => $this->option('position', 'President'), 'category_id' => $this->option('member_category', 'Founder member')]);

        $decide($this->clerk('hr.committees'))->assertSessionHas('success');
        $this->assertSame('Md. Harun (Committee President)', $leave->fresh()->approver);
    }

    public function test_unused_leave_carries_forward_only_for_types_that_allow_it(): void
    {
        $this->apply(['leave_type_id' => $this->type('Earned Leave')->id]);
        $used = Leave::first()->days;
        $this->actingAs($this->head)->post('/hr/leave/' . Leave::first()->id . '/decide', ['status' => 'approved']);
        $this->balance($this->teacher);

        Carbon::setTestNow('2027-01-01 01:00:00');
        $this->artisan('hr:leave-balances')->assertSuccessful();

        $earned = $this->balance($this->teacher, 'Earned Leave', 2027);
        $this->assertEquals([15.0, 15 - $used, 30 - $used], [$earned['entitled'], $earned['carried'], $earned['remaining']]);
        $this->assertEquals(0, $this->balance($this->teacher, 'Casual Leave', 2027)['carried']);

        // changing a type changes this year, not the past
        $this->type('Casual Leave')->update(['days_per_year' => 12]);
        $this->assertEquals(12, $this->balance($this->teacher, 'Casual Leave', 2027)['entitled']);
        $this->assertEquals(20, $this->balance($this->teacher, 'Casual Leave', 2026)['entitled']);
        // maternity leave is only prepared for women
        $this->assertSame(0, DB::table('leave_balances')->where('employee_id', $this->teacher->id)->where('leave_type_id', $this->type('Maternity Leave')->id)->count());
    }

    public function test_reports_today_and_permissions(): void
    {
        $this->apply(['starts_on' => '2026-03-02', 'ends_on' => '2026-03-03']);
        $this->actingAs($this->head)->post('/hr/leave/' . Leave::first()->id . '/decide', ['status' => 'approved']);

        $this->actingAs($this->admin)->getJson('/hr/leave/today')->assertOk()->assertJsonPath('0.name', 'Abdul Karim')->assertJsonCount(1);

        foreach (['period&year=2026&month=3', 'period&year=2026', 'balance', "history&employee={$this->teacher->id}", 'today'] as $q) {
            $this->actingAs($this->admin)->get("/hr/leave/reports?type={$q}")->assertOk();
            $this->actingAs($this->admin)->get("/hr/leave/reports/print?type={$q}")->assertOk()->assertSee($q === 'balance' ? 'Bina Das' : 'Abdul Karim');
        }

        $rows = $this->actingAs($this->admin)->get('/hr/leave/reports?type=period&year=2026&month=3')->viewData('page')['props']['table']['rows'];
        $this->assertSame('2', $rows[0][6]);

        foreach (['/hr/leave/types', '/hr/leave/apply', '/hr/leave/approval', '/hr/leave/balance', '/hr/leave/reports'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
            $this->actingAs($this->makeUser(User::ROLE_TEACHER))->get($url)->assertForbidden();
        }
    }

    public function test_leave_types_are_editable_and_used_ones_are_kept(): void
    {
        $data = ['name_en' => 'Hajj Leave', 'applies_to' => 'both', 'days_per_year' => '', 'is_paid' => 1, 'needs_document' => 0, 'carry_forward' => 0, 'is_active' => 1];
        $this->actingAs($this->admin)->post('/hr/leave/types', $data)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->actingAs($this->admin)->post('/hr/leave/types', $data)->assertSessionHasErrors('name_en');
        $this->actingAs($this->admin)->post('/hr/leave/types', ['name_en' => 'X', 'applies_to' => 'all', 'days_per_year' => -1] + $data)->assertSessionHasErrors(['applies_to', 'days_per_year']);
        $this->apply();
        $this->balance($this->teacher);
        $this->actingAs($this->admin)->delete('/hr/leave/types/' . $this->type('Casual Leave')->id)->assertSessionHasErrors('type');
        $this->actingAs($this->admin)->delete('/hr/leave/types/' . $this->type('Hajj Leave')->id)->assertSessionHas('success');
    }
}
