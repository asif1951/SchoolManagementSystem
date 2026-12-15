<?php

namespace Tests\Feature;

use App\Models\Gallery;
use App\Models\Hr\Employee;
use App\Models\Notice;
use App\Models\WebsiteAbout;
use App\Models\WebsiteEvent;
use App\Models\WebsiteHero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/**
 * The pages visitors see. They must open on an empty school and on a filled one, the first time and again from the
 * cache. A store that serialises (the live server's does) is used, not the in-memory one of the other tests.
 */
class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    private const TEACHER_KEYS = ['id', 'name', 'designation', 'department', 'qualification', 'photo', 'bio', 'phone', 'email'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'database']);
        Cache::flush();
    }

    public function test_the_public_pages_open_with_nothing_in_the_database(): void
    {
        foreach ([1, 2] as $visit) {                                                     // the second one reads the cache
            $this->get('/')->assertOk()->assertInertia(fn (Page $p) => $p->component('Welcome')
                ->where('hero', null)->where('about', null)->where('teachers', [])->where('teachersCount', 0)
                ->has('notices.data', 0)->has('newsEvents', 0)->has('upcomingEvents', 0)->has('galleries.data', 0)
                ->where('stats.students', 0)->where('stats.teachers', 0)->where('stats.classes', 0)->has('stats.yearsOfExcellence'));
            $this->get('/about')->assertOk()->assertInertia(fn (Page $p) => $p->component('PublicAbout')->where('about', null)->has('teachers', 0));
            $this->get('/teachers')->assertOk()->assertInertia(fn (Page $p) => $p->component('Teachers')->has('teachers', 0)->where('hero', null));
        }
    }

    public function test_the_public_pages_show_what_is_there_in_the_same_shape(): void
    {
        foreach (range(1, 5) as $n) {
            Employee::create(['kind' => 'teacher', 'name_en' => "Teacher {$n}", 'status' => 'active', 'show_on_website' => true, 'website_order' => $n,
                'phone' => "0170000000{$n}", 'website_contact' => $n === 1, 'joining_date' => '2020-01-01']);
        }
        Employee::create(['kind' => 'teacher', 'name_en' => 'Hidden Teacher', 'status' => 'active', 'show_on_website' => false]);
        WebsiteHero::create(['hero_title' => 'Welcome', 'button1_show' => true, 'button1_text' => 'Results', 'button1_page' => 'student-results', 'button2_show' => false]);
        WebsiteAbout::create(['about_title' => 'About us', 'mission' => 'Teach well']);
        Notice::create(['title' => 'Holiday', 'notice_date' => now()->toDateString(), 'status' => 'published']);
        WebsiteEvent::create(['title' => 'Sports', 'event_date' => now()->addDay()->toDateString(), 'status' => 'upcoming']);
        Gallery::create(['title' => 'Day one', 'image' => 'gallery/a.jpg']);

        foreach ([1, 2] as $visit) {
            $this->get('/')->assertOk()->assertInertia(fn (Page $p) => $p->component('Welcome')
                ->has('teachers', 4)->where('teachersCount', 4)->where('teachers.0.name', 'Teacher 1')->where('teachers.0.phone', '01700000001')->where('teachers.1.phone', null)
                ->where('teachers.0', fn ($t) => collect($t)->keys()->sort()->values()->all() === collect(self::TEACHER_KEYS)->sort()->values()->all())
                ->where('hero.title', 'Welcome')->where('hero.button1.page', 'result')->where('hero.button1.show', true)->where('hero.button2.show', false)
                ->where('about.title', 'About us')->where('about.mission', 'Teach well')->where('about.vision', null)
                ->where('notices.data.0.title', 'Holiday')->where('upcomingEvents.0.title', 'Sports')->has('newsEvents', 0)->where('galleries.data.0.title', 'Day one')->where('stats.teachers', 6));
            $this->get('/about')->assertOk()->assertInertia(fn (Page $p) => $p->has('teachers', 4)->where('teachers.0.name', 'Teacher 1')->where('about.title', 'About us'));
            $this->get('/teachers')->assertOk()->assertInertia(fn (Page $p) => $p->has('teachers', 5)->has('featured', 2));
        }
    }
}
