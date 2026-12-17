<?php

namespace Tests\Feature;

use App\Models\OnlineApplication;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\StudentRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

/** The admission form: office entry (new / update / re-admission), its settings, the print, and the online landing page. */
class AdmissionFormTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;
    private SchoolClass $six;
    private SchoolClass $seven;          // next session
    private Student $kid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        $this->six = $this->makeClass('Class 6', 'A', 2026);
        $this->seven = $this->makeClass('Class 7', 'A', 2027);
        $this->kid = app(StudentRegistry::class)->admit([
            'name_en' => 'Rahim Uddin', 'dob' => '2015-04-02', 'gender' => 'Male', 'father_name' => 'Karim Uddin',
            'guardian_mobile' => '01711000222', 'present_address' => 'Old Road', 'class_id' => $this->six->id, 'roll_number' => '4',
        ], $this->admin);
    }

    private function user(array $abilities): User
    {
        $slug = 'r_' . substr(md5(json_encode($abilities)), 0, 8);
        Role::firstOrCreate(['slug' => $slug], ['name' => $slug, 'abilities' => $abilities, 'is_system' => false]);

        return $this->makeUser($slug);
    }

    private function child(array $over = []): array
    {
        return $over + ['name_en' => 'Nusrat Jahan', 'dob' => '2016-01-10', 'gender' => 'Female', 'father_name' => 'Abdul Jalil', 'guardian_mobile' => '01711000111'];
    }

    public function test_the_office_page_opens_for_each_kind_and_finds_a_student(): void
    {
        foreach (['new', 'update', 'readmit'] as $kind) {
            $this->actingAs($this->admin)->get(route('sm.admission-form.show', ['kind' => $kind]))->assertOk()
                ->assertInertia(fn (Assert $p) => $p->component('StudentModule/AdmissionForm')->where('kind', $kind)->has('fields'));
        }

        $this->actingAs($this->admin)->get(route('sm.admission-form.find', ['q' => 'Rahim']))->assertOk()->assertJsonPath('0.id', $this->kid->profile_id);
        $this->actingAs($this->admin)->get(route('sm.admission-form.show', ['kind' => 'update', 'profile' => $this->kid->profile_id]))
            ->assertInertia(fn (Assert $p) => $p->where('student.values.present_address', 'Old Road'));
    }

    public function test_a_new_admission_at_the_office_is_saved_at_once(): void
    {
        $this->actingAs($this->admin)->post(route('sm.admission-form.store'), $this->child(['kind' => 'new', 'class_id' => $this->six->id, 'blood_group' => 'B+']))
            ->assertRedirect()->assertSessionHas('admission_saved');

        $p = StudentProfile::where('name_en', 'Nusrat Jahan')->firstOrFail();
        $this->assertSame('B+', $p->blood_group);
        $this->assertSame(1, Student::where('profile_id', $p->id)->where('class_id', $this->six->id)->count());

        // the required fields follow the settings
        $this->actingAs($this->admin)->post(route('sm.admission-form.store'), ['kind' => 'new', 'name_en' => 'X', 'guardian_mobile' => '01711000999', 'class_id' => $this->six->id])
            ->assertSessionHasErrors(['dob', 'gender', 'father_name']);
    }

    public function test_the_online_form_asks_what_the_office_form_asks_and_the_office_sees_it(): void
    {
        $this->get(route('admission.show'))->assertOk()->assertInertia(fn (Assert $p) => $p->has('sessions')->has('shifts')->has('mediums')->has('classes.0.shift_id')->has('classes.0.name'));

        $evening = \App\Models\Shift::create(['name' => 'Evening test', 'sort_order' => 9, 'is_active' => true]);
        $send = fn (array $over) => $this->post(route('admission.store'), $this->child($over + [
            'kind' => 'new', 'academic_year' => '2027', 'class_name' => 'Class 7', 'medium_id' => $this->seven->medium_id, 'shift_id' => $this->seven->shift_id,
        ]));

        $send(['shift_id' => $evening->id])->assertSessionHasErrors('class_name');
        $send(['class_name' => 'Class 6'])->assertSessionHasErrors('class_name');   // a class of another session
        $send(['class_name' => null])->assertSessionHasErrors('class_name');
        // a visitor cannot choose the section or the roll: only the office gives them
        $send(['class_id' => $this->seven->id, 'roll_number' => '12'])->assertSessionHasNoErrors();

        $a = OnlineApplication::latest('id')->firstOrFail();
        $this->assertSame([null, null, 'Class 7', '2027'], [$a->class_id, $a->roll_number, $a->class_name, $a->academic_year]);

        $this->actingAs($this->admin)->get(route('sm.online-admissions.index'))
            ->assertInertia(fn (Assert $p) => $p->where('applications.data.0.class_id', null)->where('applications.data.0.roll', null));
    }

    public function test_the_online_class_list_has_one_entry_per_class_not_per_section(): void
    {
        $this->makeClass('Class 7', 'B', 2027);

        $names = collect($this->get(route('admission.show'))->viewData('page')['props']['classes'])->where('session', '2027')->pluck('name');

        $this->assertSame($names->unique()->values()->all(), $names->values()->all());
        $this->assertSame(1, $names->filter(fn ($n) => $n === 'Class 7')->count());
    }

    public function test_medium_and_shift_are_offered_and_the_class_must_belong_to_them(): void
    {
        $evening = \App\Models\Shift::create(['name' => 'Evening test', 'sort_order' => 9, 'is_active' => true]);

        $this->actingAs($this->admin)->get(route('sm.admission-form.show'))
            ->assertInertia(fn (Assert $p) => $p->has('shifts')->has('mediums')->has('classes.0.shift_id')->has('classes.0.medium_id'));

        $send = fn (int $shift) => $this->actingAs($this->admin)->post(route('sm.admission-form.store'),
            $this->child(['kind' => 'new', 'class_id' => $this->six->id, 'shift_id' => $shift, 'medium_id' => $this->six->medium_id]));

        $send($evening->id)->assertSessionHasErrors('class_id');
        $this->assertSame(0, StudentProfile::where('name_en', 'Nusrat Jahan')->count());

        $send($this->six->shift_id)->assertSessionHasNoErrors();
        $this->assertSame(1, StudentProfile::where('name_en', 'Nusrat Jahan')->count());

        $this->actingAs($this->admin)->get(route('sm.admission-form.print', ['profile' => $this->kid->profile_id]))->assertOk()->assertSee($this->six->shift_name);
    }

    public function test_an_update_changes_only_what_was_filled_and_a_readmission_enrolls(): void
    {
        $this->actingAs($this->admin)->post(route('sm.admission-form.store'), ['kind' => 'update', 'profile_id' => $this->kid->profile_id, 'present_address' => 'New Road', 'father_name' => ''])
            ->assertRedirect()->assertSessionHasNoErrors();
        $p = $this->kid->profile->fresh();
        $this->assertSame('New Road', $p->present_address);
        $this->assertSame('Karim Uddin', $p->father_name);                 // empty = unchanged

        $this->actingAs($this->admin)->post(route('sm.admission-form.store'), ['kind' => 'readmit', 'profile_id' => $this->kid->profile_id, 'class_id' => $this->seven->id, 'roll_number' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(Student::where('profile_id', $this->kid->profile_id)->where('class_id', $this->seven->id)->exists());
    }

    public function test_settings_hide_and_require_fields_but_name_and_mobile_stay(): void
    {
        $fields = ['father_name' => ['show' => false, 'required' => false], 'mother_name' => ['show' => true, 'required' => true],
                   'name_en' => ['show' => false, 'required' => false], 'guardian_mobile' => ['show' => false, 'required' => false]];

        $this->actingAs($this->admin)->put(route('sm.admission-form.settings'), ['title' => 'Bhorti Form', 'fields' => $fields, 'online_enabled' => true, 'online_kinds' => ['new']])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get(route('sm.admission-form.show'))->assertInertia(fn (Assert $p) => $p
            ->where('settings.title', 'Bhorti Form')
            ->where('settings.fields.father_name.show', false)
            ->where('settings.fields.mother_name.required', true)
            ->where('settings.fields.name_en.show', true)
            ->where('settings.fields.guardian_mobile.required', true));

        $this->actingAs($this->admin)->post(route('sm.admission-form.store'), $this->child(['kind' => 'new', 'class_id' => $this->six->id]))->assertSessionHasErrors('mother_name');

        $this->actingAs($this->user(['students.view', 'students.create']))->put(route('sm.admission-form.settings'), ['title' => 'x', 'fields' => $fields])->assertForbidden();
    }

    public function test_the_form_prints_blank_and_filled(): void
    {
        $blank = $this->actingAs($this->admin)->get(route('sm.admission-form.print'))->assertOk()->getContent();
        $this->assertStringContainsString('Admission form', $blank);
        $this->assertStringContainsString('Guardian mobile', $blank);
        $this->assertStringContainsString('Class / Section</td>', $blank);   // the office's own blank form keeps the section and the roll

        $filled = $this->actingAs($this->admin)->get(route('sm.admission-form.print', ['kind' => 'update', 'profile' => $this->kid->profile_id]))->assertOk()->getContent();
        $this->assertStringContainsString('Rahim Uddin', $filled);
        $this->assertStringContainsString('02/04/2015', $filled);

        $this->assertStringContainsString('Generated By : SoftNiiq', $filled);
        $this->get(route('admission.print'))->assertOk()->assertSee('Generated By : SoftNiiq');   // the landing page prints a blank form without a login

        // the website's blank form leaves the section and the roll to the office; the office's own print keeps them
        // (the "For office use" box at the bottom keeps its own section and roll lines: that is where the office writes them)
        $this->get(route('admission.print', ['kind' => 'new']))->assertDontSee('Class / Section</td>', false)->assertDontSee('Roll / Student code')->assertSee('Class</td>', false)->assertSee('For office use');
        $this->assertStringContainsString('Class / Section</td>', $filled);
        $this->assertStringContainsString('Roll / Student code', $filled);
    }

    public function test_online_new_admission_goes_to_the_office_for_approval(): void
    {
        $this->get(route('admission.show'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('PublicAdmission'));

        $this->post(route('admission.store'), $this->child(['kind' => 'new', 'class_name' => 'Class 7', 'permanent_address' => 'Village']))->assertRedirect(route('admission.show'));
        $app = OnlineApplication::where('kind', 'new')->firstOrFail();
        $this->assertSame('Village', $app->permanent_address);
        $this->assertFalse(StudentProfile::where('name_en', 'Nusrat Jahan')->exists());   // nothing saved until approved

        $this->actingAs($this->admin)->post(route('sm.online-admissions.approve', $app), ['class_id' => $this->seven->id])->assertRedirect();
        $this->assertSame('Village', StudentProfile::where('name_en', 'Nusrat Jahan')->value('permanent_address'));
    }

    public function test_an_old_student_must_be_confirmed_before_an_online_update(): void
    {
        // without confirming, nothing is accepted
        $this->post(route('admission.store'), ['kind' => 'update', 'present_address' => 'Hacked'])->assertSessionHasErrors('code');

        // a wrong mobile tells nothing
        $this->post(route('admission.verify'), ['code' => $this->kid->profile->code, 'mobile' => '01799999999'])->assertSessionHasErrors('code');

        $this->post(route('admission.verify'), ['code' => $this->kid->profile->code, 'mobile' => '01711000222'])->assertSessionHasNoErrors();
        $this->get(route('admission.show'))->assertInertia(fn (Assert $p) => $p->where('verified.name', 'Rahim Uddin')->where('verified.values.brn', null));

        $this->post(route('admission.store'), ['kind' => 'update', 'present_address' => 'Lake Road', 'name_en' => 'Rahim Uddin'])->assertRedirect(route('admission.show'));
        $app = OnlineApplication::where('kind', 'update')->firstOrFail();
        $this->assertSame($this->kid->profile_id, $app->profile_id);
        $this->assertSame('Old Road', $this->kid->profile->fresh()->present_address);      // not yet

        $this->actingAs($this->admin)->get(route('sm.online-admissions.index', ['kind' => 'update']))
            ->assertInertia(fn (Assert $p) => $p->where('applications.data.0.changes.present_address', ['Old Road', 'Lake Road'])->missing('applications.data.0.changes.name_en'));

        $this->actingAs($this->admin)->post(route('sm.online-admissions.approve', $app), [])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Lake Road', $this->kid->profile->fresh()->present_address);
        $this->assertSame('approved', $app->fresh()->status);
    }

    public function test_an_online_readmission_is_enrolled_when_approved(): void
    {
        $this->post(route('admission.verify'), ['code' => $this->kid->profile->code, 'mobile' => '01711000222']);
        $this->post(route('admission.store'), ['kind' => 'readmit', 'class_name' => 'Class 7'])->assertRedirect(route('admission.show'));
        $app = OnlineApplication::where('kind', 'readmit')->firstOrFail();

        $this->actingAs($this->admin)->post(route('sm.online-admissions.approve', $app), [])->assertSessionHasErrors('class_id');
        $this->actingAs($this->admin)->post(route('sm.online-admissions.approve', $app), ['class_id' => $this->seven->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(Student::where('profile_id', $this->kid->profile_id)->where('class_id', $this->seven->id)->exists());
    }

    public function test_online_kinds_follow_the_settings(): void
    {
        $this->actingAs($this->admin)->put(route('sm.admission-form.settings'), ['title' => 'Admission form', 'fields' => [], 'online_enabled' => true, 'online_kinds' => ['update']]);
        auth()->logout();

        $this->post(route('admission.store'), $this->child(['kind' => 'new', 'class_name' => 'Class 7']))->assertSessionHasErrors('kind');
        $this->assertSame(0, OnlineApplication::count());
    }

    public function test_a_user_without_edit_cannot_update_from_the_form(): void
    {
        $clerk = $this->user(['students.view', 'students.create']);

        $this->actingAs($clerk)->post(route('sm.admission-form.store'), ['kind' => 'update', 'profile_id' => $this->kid->profile_id, 'present_address' => 'X'])->assertForbidden();
        $this->assertSame('Old Road', $this->kid->profile->fresh()->present_address);
    }
}
