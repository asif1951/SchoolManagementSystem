<?php

namespace Tests\Feature;

use App\Models\Achievement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class AchievementTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function row(array $more = []): array
    {
        return $more + ['title' => 'Science fair champion', 'date' => '2026-03-10', 'body' => 'First place in the district.', 'published' => true];
    }

    public function test_the_admin_adds_edits_and_deletes_with_large_photos_made_small(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_TEACHER))->post(route('website-management.achievements.store'), $this->row())->assertForbidden();

        $this->actingAs($this->makeUser(User::ROLE_ADMIN))->post(route('website-management.achievements.store'), $this->row(['photos' => [
            UploadedFile::fake()->image('big.jpg', 4000, 3000), UploadedFile::fake()->image('two.png', 300, 200),
        ]]))->assertSessionHasNoErrors();

        $a = Achievement::firstOrFail();
        $this->assertCount(2, $a->photos);
        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($a->photos[0]));
        $this->assertSame([1920, 1440], [$width, $height]);

        // keep the second only; a path that is not its own cannot be slipped in
        $this->post(route('website-management.achievements.update', $a->id), $this->row(['title' => 'Changed', 'keep' => [$a->photos[1], 'website/logo/other.png']]))->assertSessionHasNoErrors();
        $this->assertSame([$a->photos[1]], $a->fresh()->photos);
        Storage::disk('public')->assertMissing($a->photos[0]);

        $this->delete(route('website-management.achievements.destroy', $a->id));
        $this->assertSame(0, Achievement::count());
        Storage::disk('public')->assertMissing($a->photos[1]);
    }

    public function test_the_public_pages_show_published_ones_filtered_and_paged_on_the_server(): void
    {
        foreach (range(1, 14) as $n) {
            Achievement::create($this->row(['title' => "Award {$n}", 'date' => sprintf('2026-01-%02d', $n)]));
        }
        Achievement::create($this->row(['title' => 'Old award', 'date' => '2025-05-01']));
        $hidden = Achievement::create($this->row(['title' => 'Secret', 'published' => false]));

        $this->get(route('achievements'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('PublicAchievements')
            ->has('rows.data', 12)->where('rows.total', 15)->where('rows.data.0.title', 'Award 14'));
        $this->get(route('achievements', ['page' => 2]))->assertInertia(fn (Assert $p) => $p->has('rows.data', 3));
        $this->get(route('achievements', ['year' => 2025]))->assertInertia(fn (Assert $p) => $p->where('rows.total', 1));
        $this->get(route('achievements', ['search' => 'Award 3']))->assertInertia(fn (Assert $p) => $p->where('rows.total', 1));
        $this->get('/')->assertInertia(fn (Assert $p) => $p->has('achievements', 3)->where('achievements.0.title', 'Award 14'));
        $this->get(route('achievements.show', Achievement::where('title', 'Award 1')->value('id')))->assertOk();
        $this->get(route('achievements.show', $hidden->id))->assertNotFound();

        $this->actingAs($this->makeUser(User::ROLE_ADMIN))->get(route('website-management.achievements', ['status' => 'draft']))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('rows.total', 1));
    }
}
