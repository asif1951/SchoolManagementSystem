<?php

namespace Tests\Feature;

use App\Models\Notice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoticePagesTest extends TestCase
{
    use RefreshDatabase;

    private function notice(array $with = []): Notice
    {
        return Notice::create($with + ['title' => 'Final exam result', 'notice_date' => '2026-12-15', 'status' => 'published']);
    }

    public function test_the_home_page_has_one_notice_list_of_published_notices(): void
    {
        $this->notice(['title' => 'Holiday']);
        $this->notice(['title' => 'Hidden', 'status' => 'draft']);

        $this->get('/')->assertInertia(fn ($page) => $page->has('notices.data', 1)->where('notices.data.0.title', 'Holiday')->missing('otherNotices'));
    }

    public function test_every_published_notice_can_be_listed_searched_and_read(): void
    {
        $a = $this->notice(['title' => 'Admission Notice 2027', 'description' => 'Forms are open.']);
        $this->notice(['title' => 'Holiday List']);
        $draft = $this->notice(['title' => 'Secret', 'status' => 'draft']);

        $this->get('/notices')->assertOk()->assertInertia(fn ($page) => $page->component('PublicNotices')->has('rows.data', 2));
        $this->get('/notices?search=holiday')->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.title', 'Holiday List'));

        $this->get("/notices/{$a->id}")->assertOk()->assertInertia(fn ($page) => $page->component('PublicNotice')->where('notice.title', 'Admission Notice 2027')->where('notice.description', 'Forms are open.'));
        $this->get("/notices/{$draft->id}")->assertNotFound();
    }
}
