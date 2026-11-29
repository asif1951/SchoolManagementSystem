<?php

namespace Tests\Feature;

use App\Models\Hr\Employee;
use App\Models\Hr\HrOption;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use App\Services\RoutineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

/** HR is where a teacher exists; everything else takes the person from there. */
class HrTeacherLinkTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;
    private Employee $karim;
    private Employee $rahim;
    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        $this->karim = $this->teacher('Karim Sir');
        $this->rahim = $this->teacher('Rahim Sir');
        $this->class = $this->makeClass('Class 6', 'A', attrs: ['subjects' => ['Math']]);
    }

    private function teacher(string $name): Employee
    {
        return Employee::create(['kind' => 'teacher', 'name_en' => $name, 'gender' => 'Male', 'phone' => '01712345678', 'joining_date' => '2020-01-01',
            'designation_id' => HrOption::where('group', 'teacher_designation')->value('id')]);
    }

    public function test_a_teacher_without_a_login_can_be_given_work(): void
    {
        $this->actingAs($this->admin)->post('/subject-teachers', ['class_id' => $this->class->id, 'subject' => 'Math', 'teacher_ids' => [$this->karim->id]])->assertSessionHas('success');
        $this->class->assignTeacher($this->karim, $this->admin);

        $this->assertSame('Karim Sir', $this->class->fresh()->class_teacher);
        $this->assertSame('Karim Sir', $this->class->currentSubjectTeachers()['Math']->teacher_name);
        $this->assertSame(Subject::where('name', 'Math')->value('id'), $this->class->currentSubjectTeachers()['Math']->subject_id);
    }

    public function test_renaming_a_subject_or_a_person_changes_it_everywhere(): void
    {
        $this->class->assignSubjectTeacher('Math', $this->karim);
        Subject::where('name', 'Math')->first()->update(['name' => 'Mathematics']);
        $this->karim->update(['name_en' => 'Karim Uddin']);

        $row = $this->class->fresh()->currentSubjectTeachers()['Mathematics'];
        $this->assertSame('Karim Uddin', $row->teacher_name);
    }

    public function test_a_login_is_created_from_the_hr_record_and_scopes_the_teacher_to_their_classes(): void
    {
        $post = fn (User $by, array $d) => $this->actingAs($by)->post("/hr/teachers/{$this->karim->id}/login", $d);

        $post($this->admin, ['email' => 'karim@school.test', 'role' => 'teacher'])->assertSessionHasErrors('password');
        $post($this->admin, ['email' => 'karim@school.test', 'password' => 'secret-1234', 'role' => 'teacher'])->assertSessionHas('success');

        $user = User::where('email', 'karim@school.test')->firstOrFail();
        $this->assertSame([$this->karim->uid, 'Karim Sir', $user->id], [$user->uid, $user->name, $this->karim->fresh()->user_id]);
        $post($this->admin, ['email' => 'second@school.test', 'password' => 'secret-1234', 'role' => 'teacher'])->assertSessionHasErrors('email');

        $this->assertSame([], $user->fresh()->ownedClassIds());
        $this->class->assignTeacher($this->karim);
        $this->assertSame([$this->class->id], User::find($user->id)->ownedClassIds());

        // the account of one person cannot be given to another
        $this->actingAs($this->admin)->post("/hr/teachers/{$this->rahim->id}/login", ['email' => 'karim@school.test', 'role' => 'teacher'])->assertSessionHasErrors('email');
    }

    public function test_the_users_screen_cannot_make_a_teacher_without_an_hr_record(): void
    {
        $this->actingAs($this->admin)->post('/users', ['name' => 'X', 'email' => 'x@school.test', 'password' => 'secret-1234', 'role' => 'teacher', 'status' => 'active'])->assertSessionHasErrors('role');
        $cashier = $this->makeUser(User::ROLE_CASHIER);
        $this->actingAs($this->admin)->put("/users/{$cashier->id}", ['name' => 'C', 'email' => $cashier->email, 'role' => 'teacher', 'status' => 'active'])->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'x@school.test']);
    }

    public function test_leaving_hands_back_all_work_and_switches_the_login_off(): void
    {
        $login = $this->makeUser(User::ROLE_TEACHER);
        $leaver = Employee::of($login);
        $leaver->update(['joining_date' => '2020-01-01']);
        $this->class->assignTeacher($leaver);
        $this->class->setSubjectTeachers('Math', [$leaver, $this->rahim]);
        $routine = app(RoutineService::class);
        $routine->ensureDefaultPeriods();
        $period = $routine->periodsForClass($this->class)->where('is_break', false)->first();
        $routine->setCell($this->class->fresh(), 0, $period->id, 'Math', null, $leaver->id);
        $routine->publish($this->class->fresh(), $this->admin);

        $this->actingAs($this->admin)->get("/hr/teachers/{$leaver->id}")->assertOk()->assertInertia(fn ($page) => $page->has('workload.class_teacher', 1)->has('workload.subjects', 1)->where('workload.periods', 1));
        $this->actingAs($this->admin)->post("/hr/teachers/{$leaver->id}/status", ['status' => 'resigned', 'left_on' => now()->toDateString(), 'leaving_reason' => 'Moved'])->assertSessionHas('success');

        $class = $this->class->fresh();
        $this->assertNull($class->class_teacher_id);
        $this->assertSame([$this->rahim->id], $class->currentSubjectTeacherLists()['Math']->pluck('teacher_id')->all());
        $this->assertDatabaseMissing('class_routine_slots', ['teacher_id' => $leaver->id]);
        $this->assertStringNotContainsString("\"teacher_id\":{$leaver->id},", json_encode(\App\Models\ClassRoutine::first()->published_slots) . ',');
        $this->assertSame('inactive', $login->fresh()->status);
        $this->assertDatabaseHas('class_teacher_assignments', ['teacher_id' => $leaver->id]);          // history stays
        $this->assertNotContains($leaver->id, Employee::teacherOptions()->pluck('id')->all());
        $this->actingAs($this->admin)->post('/subject-teachers', ['class_id' => $class->id, 'subject' => 'Math', 'teacher_ids' => [$leaver->id]])->assertSessionHasErrors('teacher_ids.0');

        $this->actingAs($this->admin)->post("/hr/teachers/{$leaver->id}/status", ['status' => 'active', 'login' => true])->assertSessionHas('success');
        $this->assertSame('active', $login->fresh()->status);
    }

    public function test_an_account_without_an_hr_record_sees_no_ones_teaching(): void
    {
        $role = \App\Models\Role::create(['slug' => 'own_only', 'name' => 'Own', 'abilities' => ['teaching.own', 'routine.view'], 'is_system' => false]);
        $user = $this->makeUser($role->slug);

        $this->assertSame(-1, $user->employeeId());
        $this->assertSame(-1, \App\Services\Teaching\Access::limitTo($user));
        $this->actingAs($user)->get('/teaching/plans')->assertOk();
        $this->actingAs($user)->get('/routine/teachers')->assertOk()->assertInertia(fn ($page) => $page->where('teacherId', null));
    }

    public function test_an_incomplete_record_cannot_take_leave(): void
    {
        $bare = Employee::create(['kind' => 'teacher', 'name_en' => 'Bare']);

        $this->assertTrue($bare->incomplete);
        $this->actingAs($this->admin)->post('/hr/leave', ['employee_id' => $bare->id, 'leave_type_id' => \App\Models\Hr\LeaveType::value('id'), 'starts_on' => '2026-12-06', 'ends_on' => '2026-12-07', 'half_day' => 0, 'reason' => 'x'])
            ->assertSessionHasErrors('employee_id');

        foreach (['/hr/teachers?incomplete=1', "/hr/teachers/{$bare->id}", "/hr/teachers/{$bare->id}/edit", '/hr/leave/balance', '/hr/leave/apply'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
    }
}
