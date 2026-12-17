<?php

namespace Tests\Feature;

use App\Models\JobCircular;
use App\Models\User;
use App\Models\WebsiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Others → Job Circular (people apply by email), and Website Management → Job Circular. */
class JobCircularTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 06:00:00');
        Storage::fake('public');
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function job(array $over = []): JobCircular
    {
        return JobCircular::create($over + ['title' => 'Assistant Teacher', 'job_type' => 'Full time', 'deadline' => '2027-03-20', 'published' => true]);
    }

    public function test_only_published_circulars_within_their_last_date_are_on_the_website(): void
    {
        $open = $this->job();
        $today = $this->job(['title' => 'Last day', 'deadline' => '2027-03-10']);
        $hidden = [$this->job(['published' => false]), $this->job(['deadline' => '2027-03-09'])];

        $this->get('/jobs')->assertOk()->assertInertia(fn ($p) => $p->component('PublicJobs')->where('rows.total', 2)->where('rows.data.0.title', 'Last day')
            ->where('rows.data.0.days_left', 0)->where('rows.data.0.deadline', '10 Mar 2027'));
        $this->get("/jobs/{$open->id}")->assertOk()->assertInertia(fn ($p) => $p->component('PublicJob')->where('job.days_left', 10));
        $this->get("/jobs/{$today->id}")->assertOk();

        foreach ($hidden as $job) {
            $this->get("/jobs/{$job->id}")->assertNotFound();
        }
    }

    public function test_the_page_tells_people_which_email_to_send_the_cv_to(): void
    {
        WebsiteSetting::query()->delete();
        WebsiteSetting::create(['school_name' => 'School', 'email' => 'office@school.test']);

        $own = $this->job(['apply_email' => 'hr@school.test']);
        $plain = $this->job();

        $this->get("/jobs/{$own->id}")->assertInertia(fn ($p) => $p->where('job.email', 'hr@school.test'));
        $this->get("/jobs/{$plain->id}")->assertInertia(fn ($p) => $p->where('job.email', 'office@school.test'));
    }

    public function test_there_is_no_online_application_any_more(): void
    {
        $job = $this->job();

        $this->post("/jobs/{$job->id}/apply", ['name' => 'x'])->assertNotFound();
        $this->assertFalse(Schema::hasTable('job_applications'));
        $this->assertFalse(Schema::hasColumn('job_circulars', 'online_apply'));
    }

    public function test_the_office_manages_circulars(): void
    {
        $data = ['title' => 'Math Teacher', 'job_type' => 'Part time', 'gender' => 'Any', 'deadline' => '2027-04-01', 'apply_email' => 'hr@school.test', 'published' => false];
        $url = '/website-management/job-circulars';

        $this->actingAs($this->admin)->post($url, $data + ['attachment' => UploadedFile::fake()->create('circular.pdf', 100, 'application/pdf')])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $job = JobCircular::firstOrFail();
        Storage::disk('public')->assertExists($job->file);

        $this->actingAs($this->admin)->post($url, array_merge($data, ['apply_email' => 'not-an-email']))->assertSessionHasErrors('apply_email');

        $this->actingAs($this->admin)->get("{$url}?status=draft")->assertOk()->assertInertia(fn ($p) => $p->where('rows.total', 1));
        $this->actingAs($this->admin)->get("{$url}?status=live")->assertInertia(fn ($p) => $p->where('rows.total', 0));

        $this->actingAs($this->admin)->post("{$url}/{$job->id}", array_merge($data, ['published' => true]))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get("{$url}?status=live")->assertInertia(fn ($p) => $p->where('rows.total', 1));
        $this->actingAs($this->admin)->get("{$url}?search=Math&type=Part time")->assertInertia(fn ($p) => $p->where('rows.total', 1));

        $this->actingAs($this->admin)->delete("{$url}/{$job->id}")->assertSessionHas('success');
        $this->assertSame(0, JobCircular::count());
        Storage::disk('public')->assertMissing($job->file);
    }

    public function test_only_those_who_manage_the_website_can_change_circulars(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)->get('/website-management/job-circulars')->assertForbidden();
        $this->actingAs($teacher)->post('/website-management/job-circulars', ['title' => 'x'])->assertForbidden();
    }
}
