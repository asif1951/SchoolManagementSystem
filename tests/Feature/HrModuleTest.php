<?php

namespace Tests\Feature;

use App\Models\Hr\Committee;
use App\Models\Hr\Employee;
use App\Models\Hr\HrOption;
use App\Models\Hr\Training;
use App\Models\Role;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class HrModuleTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
    }

    private function option(string $group, ?string $name = null): int
    {
        return HrOption::where('group', $group)->when($name, fn ($q) => $q->where('name', $name))->orderBy('sort_order')->value('id');
    }

    private function holder(string ...$abilities): User
    {
        $slug = 'hr_' . uniqid();
        Role::create(['slug' => $slug, 'name' => $slug, 'abilities' => $abilities, 'is_system' => false]);

        return $this->makeUser($slug);
    }

    private function data(array $over = []): array
    {
        return $over + ['name_en' => 'Abdul Karim', 'name_bn' => 'আব্দুল করিম', 'gender' => 'Male', 'phone' => '+880 1712-345678', 'designation_id' => $this->option('teacher_designation'),
            'joining_date' => '2020-01-15', 'date_of_birth' => '1985-05-05', 'nid' => '1234567890', 'basic_salary' => 22000, 'bank_account_no' => '0012-345',
            'education' => [['degree' => 'MA', 'year' => 2008]]];
    }

    private function teacher(array $over = []): Employee
    {
        $this->actingAs($this->admin)->post('/hr/teachers', $this->data($over))->assertSessionHasNoErrors()->assertSessionHas('success');

        return Employee::latest('id')->firstOrFail();
    }

    public function test_a_teacher_is_added_with_files_an_id_and_a_tidy_mobile(): void
    {
        $e = $this->teacher(['subject_id' => Subject::findOrCreateByName('Math')->id, 'photo' => UploadedFile::fake()->image('p.jpg', 600, 700), 'signature' => UploadedFile::fake()->image('s.png', 300, 100)]);

        $this->assertSame('teacher', $e->kind);
        $this->assertMatchesRegularExpression('/^\d{2}2\d{5}$/', $e->uid);
        $this->assertSame('01712345678', $e->phone);
        $this->assertEquals(22000, $e->basic_salary);
        Storage::disk('public')->assertExists($e->photo);
        Storage::disk('local')->assertExists($e->signature);
        $this->assertStringNotContainsString('22000', (string) DB::table('audit_logs')->where('event', 'hr.created')->value('changes'));
    }

    public function test_entries_are_validated(): void
    {
        $this->teacher(['mpo_index' => 'N-100']);
        $post = fn (array $d) => $this->actingAs($this->admin)->post('/hr/teachers', $this->data($d));

        $post([])->assertSessionHasErrors('nid');                                                     // same NID
        $post(['nid' => '999', 'phone' => '123', 'gender' => 'X', 'name_en' => ''])->assertSessionHasErrors(['nid', 'gender', 'name_en']);
        $post(['nid' => null, 'phone' => '12345'])->assertSessionHasErrors('phone');
        $post(['nid' => null, 'mpo_index' => 'N-100'])->assertSessionHasErrors('mpo_index');
        $post(['nid' => null, 'designation_id' => $this->option('staff_designation')])->assertSessionHasErrors('designation_id');
        $post(['nid' => null, 'photo' => UploadedFile::fake()->create('p.jpg', 10, 'text/plain')])->assertSessionHasErrors('photo');
        $this->actingAs($this->admin)->post('/hr/staff', $this->data(['nid' => null, 'designation_id' => $this->option('staff_designation'), 'subject_id' => Subject::findOrCreateByName('Math')->id]))->assertSessionHasErrors('subject_id');
        $this->assertSame(1, Employee::count());
    }

    public function test_status_moves_between_current_and_old_and_nothing_is_deleted(): void
    {
        $e = $this->teacher();
        $move = fn (array $d) => $this->actingAs($this->admin)->post("/hr/teachers/{$e->id}/status", $d);
        $names = fn (string $url) => collect($this->actingAs($this->admin)->get($url)->viewData('page')['props']['people']['data'])->pluck('name')->all();

        $move(['status' => 'resigned'])->assertSessionHasErrors(['left_on', 'leaving_reason']);
        $move(['status' => 'resigned', 'left_on' => '2019-01-01', 'leaving_reason' => 'x'])->assertSessionHasErrors('left_on');
        $move(['status' => 'retired', 'left_on' => '2026-01-01', 'leaving_reason' => 'Age'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([], $names('/hr/teachers'));
        $this->assertSame(['Abdul Karim'], $names('/hr/teachers/old'));
        $this->assertSame([], $names('/hr/teachers/old?status=resigned'));

        $move(['status' => 'active'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertNull($e->fresh()->left_on);
        $this->assertSame(['Abdul Karim'], $names('/hr/teachers?search=kari'));
        // a person with anything on record (here a document) is never deleted
        $e->documents()->create(['title' => 'NID', 'path' => 'hr/documents/x.pdf', 'file_name' => 'x.pdf']);
        $this->actingAs($this->admin)->delete("/hr/teachers/{$e->id}")->assertSessionHas('error');
        $this->assertModelExists($e);
        $this->actingAs($this->admin)->get("/hr/staff/{$e->id}")->assertNotFound();
    }

    public function test_salary_and_files_are_only_for_those_allowed(): void
    {
        $e = $this->teacher();
        $this->actingAs($this->admin)->post("/hr/teachers/{$e->id}/documents", ['title' => 'NID', 'file' => UploadedFile::fake()->create('nid.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors()->assertSessionHas('success');
        $doc = $e->documents()->firstOrFail();
        Storage::disk('local')->assertExists($doc->path);

        $viewer = $this->holder('hr.view');
        $props = $this->actingAs($viewer)->get("/hr/teachers/{$e->id}")->assertOk()->viewData('page')['props'];
        $this->assertArrayNotHasKey('basic_salary', $props['person']);
        $this->assertArrayNotHasKey('bank_account_no', $props['person']);
        $this->assertSame('••••••7890', $props['person']['nid']);
        $this->assertSame([], $props['documents']);
        $this->actingAs($viewer)->get("/hr/teachers/{$e->id}/documents/{$doc->id}")->assertForbidden();
        $this->actingAs($viewer)->get('/hr/teachers/create')->assertForbidden();

        // someone who manages records but not salary cannot change it
        $clerk = $this->holder('hr.manage');
        $this->actingAs($clerk)->put("/hr/teachers/{$e->id}", $this->data(['basic_salary' => 99999, 'bank_account_no' => '1']))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertEquals(22000, $e->fresh()->basic_salary);
        $this->assertSame('0012-345', $e->fresh()->bank_account_no);
        $this->actingAs($clerk)->get("/hr/teachers/{$e->id}/documents/{$doc->id}")->assertOk()->assertDownload('nid.pdf');
        $this->actingAs($this->admin)->post("/hr/teachers/{$e->id}/documents", ['title' => 'x', 'file' => UploadedFile::fake()->create('x.exe', 5)])->assertSessionHasErrors('file');

        foreach (['/hr/teachers', '/hr/staff/training', '/hr/committees', '/hr/settings', '/hr/reminders'] as $url) {
            $this->actingAs($this->makeUser(User::ROLE_TEACHER))->get($url)->assertForbidden();
        }
    }

    public function test_training_records_and_the_received_report(): void
    {
        $a = $this->teacher();
        $b = $this->teacher(['name_en' => 'Bina Das', 'nid' => null]);
        $training = fn (array $d = []) => $this->actingAs($this->admin)->post('/hr/teachers/training', $d + ['employee_id' => $a->id, 'name' => 'Competency  Based Curriculum', 'organizer' => 'NCTB',
            'starts_on' => '2026-03-01', 'ends_on' => '2026-03-05', 'is_master_trainer' => 1, 'certificate' => UploadedFile::fake()->create('c.pdf', 20, 'application/pdf')]);

        $training()->assertSessionHasNoErrors()->assertSessionHas('success');
        $t = Training::firstOrFail();
        $this->assertSame(['teacher', 'Competency Based Curriculum', '5 days', true], [$t->participant_type, $t->name, $t->duration, $t->is_master_trainer]);
        Storage::disk('local')->assertExists($t->certificate);
        $training()->assertSessionHasErrors('name');                                                   // twice
        $training(['ends_on' => '2026-02-01', 'starts_on' => '2026-04-01'])->assertSessionHasErrors('ends_on');
        $this->actingAs($this->admin)->post('/hr/staff/training', ['employee_id' => $a->id, 'name' => 'X', 'organizer' => 'NAEM', 'starts_on' => '2026-01-01', 'ends_on' => '2026-01-01', 'is_master_trainer' => 0])->assertSessionHasErrors('employee_id');

        $report = $this->actingAs($this->admin)->get('/hr/teachers/training?view=report&training=competency based curriculum')->assertOk()->viewData('page')['props']['report'];
        $this->assertSame(['Abdul Karim'], array_column($report['received'], 'name'));
        $this->assertSame(['Bina Das'], array_column($report['missing'], 'name'));
        $this->actingAs($this->admin)->get('/hr/teachers/training/print?training=Competency Based Curriculum')->assertOk()->assertSee('Bina Das');
        $this->actingAs($this->admin)->get("/hr/staff/training/{$t->id}/certificate")->assertNotFound();
        $this->actingAs($this->admin)->get("/hr/teachers/training/{$t->id}/certificate")->assertOk();
        $this->actingAs($this->admin)->delete("/hr/teachers/training/{$t->id}")->assertSessionHas('success');
        Storage::disk('local')->assertMissing($t->certificate);
    }

    private function committee(array $over = []): Committee
    {
        $this->actingAs($this->admin)->post('/hr/committees', $over + ['type_id' => $this->option('committee_type', 'Managing Committee'), 'formed_on' => now()->subMonth()->toDateString(),
            'term_starts_on' => now()->subMonth()->toDateString(), 'status' => 'active', 'memo_no' => 'BOARD/12'])->assertSessionHasNoErrors()->assertSessionHas('success');

        return Committee::latest('id')->firstOrFail();
    }

    public function test_a_committee_takes_its_term_from_the_type_and_keeps_history(): void
    {
        $c = $this->committee();
        $this->assertSame($c->term_starts_on->addMonthsNoOverflow(24)->subDay()->toDateString(), $c->term_ends_on->toDateString());
        $this->assertSame('active', $c->state());

        $past = $this->committee(['formed_on' => '2019-01-01', 'term_starts_on' => '2019-01-01', 'term_ends_on' => '2020-12-31']);
        $this->assertSame('expired', $past->state());
        $ids = fn (string $url) => collect($this->actingAs($this->admin)->get($url)->viewData('page')['props']['committees'])->pluck('id')->all();
        $this->assertSame([$c->id], $ids('/hr/committees'));
        $this->assertSame([$past->id], $ids('/hr/committees?view=archive'));

        $this->actingAs($this->admin)->delete("/hr/committees/{$past->id}")->assertSessionHas('success');
        $this->actingAs($this->admin)->post('/hr/committees', ['type_id' => $c->type_id, 'formed_on' => '2026-01-01', 'term_starts_on' => '2026-01-01', 'status' => 'dissolved'])->assertSessionHasErrors('dissolved_on');
    }

    public function test_the_term_reminder_stops_when_a_successor_exists(): void
    {
        $c = $this->committee(['formed_on' => now()->subYears(2)->toDateString(), 'term_starts_on' => now()->subYears(2)->toDateString(), 'term_ends_on' => now()->addDays(30)->toDateString()]);
        $remind = fn () => $this->actingAs($this->admin)->getJson('/hr/reminders')->assertOk()->json();

        $this->assertSame([$c->id], array_column($remind(), 'id'));
        $this->committee(['term_ends_on' => now()->addYears(2)->toDateString()]);
        $this->assertSame([], $remind());
    }

    public function test_members_teacher_links_single_positions_and_meetings(): void
    {
        $teacher = $this->teacher(['present_address' => 'Cumilla']);
        $c = $this->committee();
        $add = fn (array $d) => $this->actingAs($this->admin)->post("/hr/committees/{$c->id}/members", $d + ['position_id' => $this->option('position', 'Member'), 'category_id' => $this->option('member_category', 'Guardian representative')]);

        $add(['name' => 'Rahim', 'position_id' => $this->option('position', 'President')])->assertSessionHasNoErrors()->assertSessionHas('success');
        $add(['name' => 'Another', 'position_id' => $this->option('position', 'President')])->assertSessionHasErrors('position_id');
        $add(['employee_id' => $teacher->id])->assertSessionHasErrors('employee_id');                  // not a teacher category
        $add(['employee_id' => $teacher->id, 'category_id' => $this->option('member_category', 'Teacher representative')])->assertSessionHasNoErrors()->assertSessionHas('success');
        $add(['employee_id' => $teacher->id, 'category_id' => $this->option('member_category', 'Teacher representative')])->assertSessionHasErrors('employee_id');
        $add(['name' => ''])->assertSessionHasErrors('name');

        [$rahim, $rep] = $c->members()->orderBy('id')->get()->all();
        $this->assertSame(['Abdul Karim', '01712345678', 'Cumilla'], [$rep->name, $rep->phone, $rep->address]);

        $meet = fn (array $d = []) => $this->actingAs($this->admin)->post("/hr/committees/{$c->id}/meetings", $d + ['held_on' => now()->toDateString(), 'agenda' => 'Budget', 'minutes' => 'Discussed', 'resolutions' => 'Approved',
            'attendance' => [$rahim->id => 1, $rep->id => 0], 'document' => UploadedFile::fake()->create('m.pdf', 10, 'application/pdf')]);
        $meet(['attendance' => [999999 => 1]])->assertSessionHasErrors('attendance');
        $meet(['agenda' => '', 'held_on' => '2000-01-01'])->assertSessionHasErrors(['agenda', 'held_on']);
        $meet()->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(1, (int) DB::table('committee_attendance')->where('present', true)->count());
        $id = DB::table('committee_meetings')->value('id');
        $this->actingAs($this->admin)->get("/hr/committees/{$c->id}/meetings/{$id}/document")->assertOk();
        $this->actingAs($this->admin)->get("/hr/committees/{$c->id}")->assertOk();

        $this->actingAs($this->admin)->delete("/hr/committees/{$c->id}/members/{$rahim->id}")->assertSessionHasErrors('member');
        $this->actingAs($this->admin)->delete("/hr/committees/{$c->id}")->assertSessionHasErrors('committee');
        // once the President has left, another may take the post
        $this->actingAs($this->admin)->put("/hr/committees/{$c->id}/members/{$rahim->id}", ['name' => 'Rahim', 'position_id' => $rahim->position_id, 'category_id' => $rahim->category_id, 'left_on' => now()->toDateString()])->assertSessionHasNoErrors()->assertSessionHas('success');
        $add(['name' => 'New President', 'position_id' => $this->option('position', 'President')])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    public function test_the_school_keeps_its_own_lists(): void
    {
        $e = $this->teacher();
        $add = fn (array $d) => $this->actingAs($this->admin)->post('/hr/settings', $d + ['is_active' => true]);

        $add(['group' => 'committee_type', 'name' => 'School Council'])->assertSessionHasErrors(['term_months', 'remind_days']);
        $add(['group' => 'committee_type', 'name' => 'School Council', 'term_months' => 12, 'remind_days' => 30])->assertSessionHasNoErrors()->assertSessionHas('success');
        $add(['group' => 'staff_designation', 'name' => 'guard'])->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->delete("/hr/settings/{$e->designation_id}")->assertSessionHasErrors('option');
        $this->actingAs($this->holder('hr.manage'))->post('/hr/settings', ['group' => 'committee_type', 'name' => 'Z', 'is_active' => true, 'term_months' => 1, 'remind_days' => 1])->assertForbidden();
        $this->actingAs($this->admin)->delete('/subjects/' . ($s = Subject::findOrCreateByName('Physics'))->id);
        $this->assertNull(Subject::find($s->id));
    }

    public function test_every_screen_opens(): void
    {
        $e = $this->teacher();
        $c = $this->committee();

        foreach (['/hr/teachers', '/hr/teachers/old', '/hr/teachers/create', "/hr/teachers/{$e->id}", "/hr/teachers/{$e->id}/edit", '/hr/teachers/training', '/hr/staff', '/hr/staff/old', '/hr/staff/create', '/hr/staff/training?view=report',
            '/hr/committees', "/hr/committees/{$c->id}", '/hr/settings', '/roles'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
    }
}
