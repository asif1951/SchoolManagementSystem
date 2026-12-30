<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VisitorCounterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // a Thursday noon in Dhaka; its week began on Saturday the 12th
        $this->travelTo(CarbonImmutable::parse('2026-12-17 12:00', 'Asia/Dhaka'));
    }

    public function test_a_browser_is_counted_once_a_day(): void
    {
        $this->postJson(route('visit'))->assertOk()->assertJson(['today' => 1, 'total' => 1])->assertPlainCookie('visited_on', '2026-12-17');

        $this->withCredentials()->withUnencryptedCookie('visited_on', '2026-12-17')->postJson(route('visit'))->assertJson(['today' => 1, 'total' => 1]);

        $this->travel(1)->days();
        $this->withCredentials()->withUnencryptedCookie('visited_on', '2026-12-17')->postJson(route('visit'))->assertJson(['today' => 1, 'total' => 2]);
    }

    public function test_crawlers_are_not_counted(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->postJson(route('visit'))->assertJson(['today' => 0, 'total' => 0]);
    }

    public function test_the_admin_dashboard_shows_the_counts_and_the_last_30_days(): void
    {
        DB::table('site_visits')->insert([['day' => '2026-12-17', 'visitors' => 7], ['day' => '2026-10-01', 'visitors' => 3]]);
        $admin = \App\Models\User::factory()->create(['role' => \App\Models\User::ROLE_ADMIN, 'status' => 'active']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertInertia(fn ($p) => $p
            ->where('visitors.today', 7)->where('visitors.total', 10)->has('visitors.days', 30)
            ->where('visitors.days.29', ['label' => '17 Dec', 'value' => 7])->where('visitors.days.0.value', 0));
    }

    public function test_the_home_page_arrives_with_the_numbers(): void
    {
        DB::table('site_visits')->insert(['day' => '2026-12-17', 'visitors' => 2]);

        $this->get('/')->assertOk()->assertInertia(fn ($p) => $p->where('visitorTotals.today', 2)->where('visitorTotals.total', 2));
    }

    public function test_week_month_year_and_total(): void
    {
        DB::table('site_visits')->insert([
            ['day' => '2025-12-31', 'visitors' => 1000],
            ['day' => '2026-03-10', 'visitors' => 100],
            ['day' => '2026-12-11', 'visitors' => 10],   // Friday: this month, last week
            ['day' => '2026-12-12', 'visitors' => 5],    // Saturday: this week
        ]);

        $this->postJson(route('visit'))->assertExactJson(['today' => 1, 'week' => 6, 'month' => 16, 'year' => 116, 'total' => 1116]);
    }
}
