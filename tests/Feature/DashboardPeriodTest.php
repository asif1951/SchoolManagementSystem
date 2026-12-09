<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

/** The dashboard's Today / Week / Month / Year / Custom dates are worked out on the server. */
class DashboardPeriodTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-15 08:00:00', 'Asia/Dhaka');   // a Sunday
    }

    private function open(array $query = []): TestResponse
    {
        return $this->actingAs($this->makeUser(User::ROLE_ADMIN))->get("/dashboard?" . http_build_query($query))->assertOk();

    }

    public function test_the_default_is_this_month(): void
    {
        $this->open()->assertInertia(fn (Assert $p) => $p->where('period.range', 'month')->where('period.from', '2026-03-01')->where('period.to', '2026-03-15'));
    }

    public function test_today_week_and_year(): void
    {
        $this->open(['range' => 'today'])->assertInertia(fn (Assert $p) => $p->where('period.from', '2026-03-15')->where('period.to', '2026-03-15'));
        $this->open(['range' => 'week'])->assertInertia(fn (Assert $p) => $p->where('period.from', '2026-03-14')->where('period.days', 2));   // the week starts on Saturday
        $this->open(['range' => 'year'])->assertInertia(fn (Assert $p) => $p->where('period.from', '2026-01-01'));
    }

    public function test_custom_dates_are_swapped_when_backwards_and_bad_input_falls_back(): void
    {
        $this->open(['range' => 'custom', 'from' => '2026-02-20', 'to' => '2026-02-10'])
            ->assertInertia(fn (Assert $p) => $p->where('period.from', '2026-02-10')->where('period.to', '2026-02-20'));
        $this->open(['range' => 'custom', 'from' => 'nonsense', 'to' => 'x'])
            ->assertInertia(fn (Assert $p) => $p->where('period.from', '2026-03-01'));
        $this->open(['range' => 'bogus'])->assertInertia(fn (Assert $p) => $p->where('period.range', 'month'));
    }
}
