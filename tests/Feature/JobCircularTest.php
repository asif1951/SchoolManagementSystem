<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\JobCircular;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Others → Job Circular with the online application, and Website Management → Job Circular. */
class JobCircularTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 06:00:00');
        Storage::fake('public');
        Storage::fake('local');
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function job(array $over = []): JobCircular
    {
        return JobCircular::create($over + ['title' => 'Assistant Teacher', 'job_type' => 'Full time', 'deadline' => '2027-03-20', 'published' => true]);
    }

    private function application(array $over = []): array
    {
        return $over + ['name' => 'Rahim Uddin', 'phone' => '01712345678', 'education' => 'MA in English', 'cv' => UploadedFile::fake()->create('cv.pdf', 200, 'application/pdf')];
    }

    public function test_only_published_circulars_within_their_last_date_are_on_the_website(): void
    {
        $open = $this->job();
        $today = $this->job(['title' => 'Last day', 'deadline' => '2027-03-10']);
        $hidden = [$this->job(['published' => false]), $this->job(['deadline' => '2027-03-09'])];

        $this->get('/jobs')->assertOk()->assertInertia(fn ($p) => $p->component('PublicJobs')->where('rows.total', 2)->where('rows.data.0.title', 'Last day')->where('rows.data.0.days_left', 0)->where('rows.data.0.deadline', '10 Mar 2027'));
        $this->get("/jobs/{$open->id}")->assertOk()->assertInertia(fn ($p) => $p->component('PublicJob')->where('job.days_left', 10));
        $this->get("/jobs/{$today->id}")->assertOk();

        foreach ($hidden as $job) {
            $this->get("/jobs/{$job->id}")->assertNotFound();
            $this->post("/jobs/{$job->id}/apply", $this->application())->assertNotFound();
        }
        $this->assertSame(0, JobApplication::count());
    }

    public function test_a_visitor_applies_and_the_files_are_private(): void
    {
        $job = $this->job();

        $this->post("/jobs/{$job->id}/apply", $this->application(['photo' => UploadedFile::fake()->image('me.jpg', 1600, 2000)]))
            ->assertSessionHasNoErrors()->assertRedirect("/jobs/{$job->id}")->assertSessionHas('job_applied');

        $a = JobApplication::firstOrFail();
        $this->assertSame('new', $a->status);
        Storage::disk('local')->assertExists([$a->cv, $a->photo]);
        Storage::disk('public')->assertMissing([$a->cv, $a->photo]);
    }

    public function test_a_visitor_cannot_set_the_status_or_the_office_note(): void
    {
        $job = $this->job();

        $this->post("/jobs/{$job->id}/apply", $this->application(['status' => 'selected', 'note' => 'hire']))->assertSessionHasNoErrors();

        $a = JobApplication::firstOrFail()->fresh();
        $this->assertSame('new', $a->status);
        $this->assertNull($a->note);
    }

    public function test_a_bad_application_is_refused_and_a_robot_stores_nothing(): void
    {
        $job = $this->job();

        $this->post("/jobs/{$job->id}/apply", ['name' => '', 'phone' => '123'])->assertSessionHasErrors(['name', 'phone', 'education', 'cv']);
        $this->post("/jobs/{$job->id}/apply", $this->application(['cv' => UploadedFile::fake()->create('cv.php', 5, 'text/x-php')]))->assertSessionHasErrors('cv');
        $this->post("/jobs/{$job->id}/apply", $this->application(['website' => 'http://spam.test']))->assertSessionHas('job_applied');
        $this->assertSame(0, JobApplication::count());

        $closed = $this->job(['online_apply' => false]);
        $this->post("/jobs/{$closed->id}/apply", $this->application())->assertNotFound();
    }

    public function test_the_office_manages_circulars(): void
    {
        $data = ['title' => 'Math Teacher', 'job_type' => 'Part time', 'gender' => 'Any', 'deadline' => '2027-04-01', 'online_apply' => true, 'published' => false];
        $url = '/website-management/job-circulars';

        $this->actingAs($this->admin)->post($url, $data + ['attachment' => UploadedFile::fake()->create('circular.pdf', 100, 'application/pdf')])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $job = JobCircular::firstOrFail();
        Storage::disk('public')->assertExists($job->file);

        $this->actingAs($this->admin)->get("{$url}?status=draft")->assertOk()->assertInertia(fn ($p) => $p->where('rows.total', 1));
        $this->actingAs($this->admin)->get("{$url}?status=live")->assertInertia(fn ($p) => $p->where('rows.total', 0));

        $this->actingAs($this->admin)->post("{$url}/{$job->id}", array_merge($data, ['published' => true]))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get("{$url}?status=live")->assertInertia(fn ($p) => $p->where('rows.total', 1));

        $this->actingAs($this->admin)->delete("{$url}/{$job->id}")->assertSessionHas('success');
        $this->assertSame(0, JobCircular::count());
        Storage::disk('public')->assertMissing($job->file);
    }

    public function test_the_office_filters_reviews_and_deletes_applications(): void
    {
        $job = $this->job();
        $this->post("/jobs/{$job->id}/apply", $this->application());
        $a = JobApplication::firstOrFail();
        $url = '/website-management/job-applications';

        $this->actingAs($this->admin)->delete("/website-management/job-circulars/{$job->id}")->assertSessionHas('error');
        $this->assertSame(1, JobCircular::count());

        $this->actingAs($this->admin)->get("{$url}?job={$job->id}&search=Rahim")->assertOk()->assertInertia(fn ($p) => $p->where('rows.total', 1));
        $this->actingAs($this->admin)->get("{$url}?status=selected")->assertInertia(fn ($p) => $p->where('rows.total', 0));

        $this->actingAs($this->admin)->put("{$url}/{$a->id}", ['status' => 'shortlisted', 'note' => 'Good'])->assertSessionHas('success');
        $this->assertSame('shortlisted', $a->fresh()->status);

        $this->actingAs($this->admin)->get("{$url}/{$a->id}/cv")->assertOk()->assertDownload("{$a->application_no}-cv.pdf");

        $this->actingAs($this->admin)->delete("{$url}/{$a->id}")->assertSessionHas('success');
        Storage::disk('local')->assertMissing($a->cv);
        $this->assertSame(0, JobApplication::count());
    }

    public function test_nobody_else_can_see_applications_or_their_files(): void
    {
        $job = $this->job();
        $this->post("/jobs/{$job->id}/apply", $this->application());
        $id = JobApplication::value('id');

        $this->get("/website-management/job-applications/{$id}/cv")->assertRedirect('/login');

        $teacher = User::factory()->create(['role' => 'teacher']);
        foreach (['', "/{$id}/cv", "/{$id}/photo"] as $path) {
            $this->actingAs($teacher)->get("/website-management/job-applications{$path}")->assertForbidden();
        }
        $this->actingAs($teacher)->delete("/website-management/job-applications/{$id}")->assertForbidden();
    }
}
