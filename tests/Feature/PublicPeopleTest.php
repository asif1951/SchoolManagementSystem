<?php

namespace Tests\Feature;

use App\Models\Hr\Employee;
use App\Models\Hr\HrOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class PublicPeopleTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private function person(array $more = []): Employee
    {
        return Employee::create($more + ['kind' => 'teacher', 'name_en' => 'Karim Sir', 'status' => 'active', 'show_on_website' => true,
            'phone' => '01712345678', 'whatsapp' => '01812345678', 'email' => 'k@x.test', 'nid' => '1234567890', 'father_name' => 'Rahim', 'joining_date' => '2020-01-01']);
    }

    public function test_teachers_and_staff_have_their_own_pages_searched_and_paged_on_the_server(): void
    {
        foreach (range(1, 13) as $n) {
            $this->person(['name_en' => sprintf('Teacher %02d', $n), 'nid' => null]);
        }
        $clerk = $this->person(['kind' => 'staff', 'name_en' => 'Office Person']);

        $this->get('/teachers')->assertOk()->assertInertia(fn (Assert $p) => $p->component('PublicPeople')->has('rows.data', 12)->where('rows.total', 13));
        $this->get('/teachers?search=Teacher+07')->assertInertia(fn (Assert $p) => $p->where('rows.total', 1));
        $this->get('/staff')->assertOk()->assertInertia(fn (Assert $p) => $p->where('rows.total', 1)->where('rows.data.0.name', 'Office Person'));
        $this->get("/staff/{$clerk->id}")->assertOk();
        $this->get("/teachers/{$clerk->id}")->assertNotFound();
    }

    public function test_a_profile_shows_only_the_private_details_that_were_ticked(): void
    {
        $e = $this->person();
        $this->get("/teachers/{$e->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('PublicPerson')
            ->where('person.name', 'Karim Sir')->where('person.phone', null)->where('person.whatsapp', null)->where('person.nid', null)->where('person.father_name', null));

        $e->update(['website_fields' => ['phone', 'father_name']]);
        $this->get("/teachers/{$e->id}")->assertInertia(fn (Assert $p) => $p
            ->where('person.phone', '01712345678')->where('person.whatsapp', '01812345678')->where('person.father_name', 'Rahim')->where('person.nid', null)->where('person.email', null));

        $e->update(['show_on_website' => false]);
        $this->get("/teachers/{$e->id}")->assertNotFound();
    }

    public function test_one_choice_applies_to_every_teacher_and_not_to_staff(): void
    {
        $a = $this->person(['nid' => null]);
        $b = $this->person(['nid' => null, 'website_fields' => ['email']]);
        $clerk = $this->person(['nid' => null, 'kind' => 'staff']);

        $this->actingAs($this->makeUser(User::ROLE_ADMIN))->put(route('hr.people.website-fields', 'teachers'), ['fields' => ['father_name']])->assertSessionHas('success');

        foreach ([$a, $b] as $e) {
            $this->get("/teachers/{$e->id}")->assertInertia(fn (Assert $p) => $p->where('person.father_name', 'Rahim')->where('person.email', null));
        }
        $this->get("/staff/{$clerk->id}")->assertInertia(fn (Assert $p) => $p->where('person.father_name', null));
    }

    public function test_a_wrong_entry_can_be_deleted_but_a_person_with_records_cannot(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $wrong = $this->person(['nid' => null]);
        $this->delete(route('hr.people.destroy', ['teachers', $wrong->id]))->assertSessionHas('success');
        $this->assertModelMissing($wrong);

        $linked = $this->person(['user_id' => $this->makeUser(User::ROLE_ADMIN)->id]);
        $this->delete(route('hr.people.destroy', ['teachers', $linked->id]))->assertSessionHas('error');
        $this->assertModelExists($linked);
    }

    public function test_a_designation_can_be_typed_for_teachers_and_staff(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $add = fn (string $kind, array $more) => $this->post(route('hr.people.store', $kind), $more + ['name_en' => 'Someone', 'gender' => 'Male', 'phone' => '01712345678', 'joining_date' => '2021-02-01']);

        foreach (['teachers' => 'teacher', 'staff' => 'staff'] as $kind => $type) {
            $add($kind, ['designation_name' => 'Robotics Coach'])->assertSessionHasNoErrors();
            $add($kind, ['designation_name' => 'Robotics Coach'])->assertSessionHasNoErrors();
            $option = HrOption::where('group', "{$type}_designation")->where('name', 'Robotics Coach')->sole();
            $this->assertSame(2, Employee::where('kind', $type)->where('designation_id', $option->id)->count());
            $add($kind, [])->assertSessionHasErrors('designation_id');
        }
    }

    public function test_experience_whatsapp_and_the_website_choice_are_saved_from_the_form(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $designation = HrOption::create(['group' => 'teacher_designation', 'name' => 'Lecturer X']);
        $this->post(route('hr.people.store', 'teachers'), [
            'name_en' => 'New Teacher', 'gender' => 'Male', 'phone' => '01712345678', 'whatsapp' => '01912345678', 'experience' => '8 years in Mathematics',
            'designation_id' => $designation->id, 'joining_date' => '2021-02-01', 'show_on_website' => 1, 'website_fields' => ['none'],
        ])->assertSessionHasNoErrors();

        $e = Employee::where('name_en', 'New Teacher')->firstOrFail();
        $this->assertSame(['01912345678', '8 years in Mathematics', []], [$e->whatsapp, $e->experience, $e->website_fields]);
    }
}
