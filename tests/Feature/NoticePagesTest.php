<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoticePagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // the migration puts the six lines the Others Notice box always had into a new school
        Notice::query()->delete();
    }

    private function notice(array $with = []): Notice
    {
        return Notice::create($with + ['title' => 'Final exam result', 'notice_date' => '2026-12-15', 'status' => 'published']);
    }

    public function test_the_home_page_keeps_the_two_boxes_apart(): void
    {
        $this->notice(['title' => 'Holiday', 'section' => 'main']);
        $this->notice(['title' => 'Book List', 'section' => 'other']);
        $this->notice(['title' => 'Hidden', 'section' => 'other', 'status' => 'draft']);

        $this->get('/')->assertInertia(fn ($page) => $page
            ->has('notices.data', 1)->where('notices.data.0.title', 'Holiday')
            ->has('otherNotices', 1)->where('otherNotices.0.title', 'Book List'));
    }

    public function test_the_office_chooses_the_box_and_the_home_page_follows(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post('/website-management/notices', ['title' => 'Syllabus 2027', 'notice_date' => '2026-12-16', 'status' => 'published', 'section' => 'other'])
            ->assertSessionHasNoErrors();
        $this->assertSame('other', Notice::firstOrFail()->section);
        $this->get('/')->assertInertia(fn ($page) => $page->where('otherNotices.0.title', 'Syllabus 2027')->has('notices.data', 0));

        $this->actingAs($admin)->post('/website-management/notices', ['title' => 'x', 'notice_date' => '2026-12-16', 'status' => 'published', 'section' => 'nowhere'])
            ->assertSessionHasErrors('section');
    }

    public function test_every_published_notice_can_be_listed_searched_and_read(): void
    {
        $a = $this->notice(['title' => 'Admission Notice 2027', 'description' => 'Forms are open.', 'section' => 'other']);
        $this->notice(['title' => 'Holiday List']);
        $draft = $this->notice(['title' => 'Secret', 'status' => 'draft']);

        $this->get('/notices')->assertOk()->assertInertia(fn ($page) => $page->component('PublicNotices')->has('rows.data', 2));
        $this->get('/notices?section=other')->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.title', 'Admission Notice 2027'));
        $this->get('/notices?search=holiday')->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.title', 'Holiday List'));

        $this->get("/notices/{$a->id}")->assertOk()->assertInertia(fn ($page) => $page->component('PublicNotice')->where('notice.title', 'Admission Notice 2027')->where('notice.description', 'Forms are open.'));
        $this->get("/notices/{$draft->id}")->assertNotFound();
    }
}
