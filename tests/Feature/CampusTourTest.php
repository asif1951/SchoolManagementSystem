<?php

namespace Tests\Feature;

use App\Models\CampusPlace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CampusTourTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_office_adds_edits_and_deletes_a_place(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/website-management/campus-tour', [
            'title' => 'Science lab', 'category' => 'Laboratory', 'body' => 'Experiments', 'video' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=3',
            'position' => 1, 'published' => true, 'photos' => [UploadedFile::fake()->image('a.jpg', 1200, 800)],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $place = CampusPlace::firstOrFail();
        $this->assertSame('dQw4w9WgXcQ', $place->video);
        Storage::disk('public')->assertExists($place->photos[0]);

        $this->actingAs($admin)->post("/website-management/campus-tour/{$place->id}", [
            'title' => 'Lab', 'category' => 'Laboratory', 'video' => 'https://example.com/x', 'published' => true, 'keep' => $place->photos,
        ])->assertSessionHasErrors('video');

        $this->actingAs($admin)->delete("/website-management/campus-tour/{$place->id}")->assertSessionHas('success');
        Storage::disk('public')->assertMissing($place->photos[0]);
        $this->assertSame(0, CampusPlace::count());
    }

    public function test_the_public_page_shows_only_published_places_filtered_and_paged(): void
    {
        foreach (range(1, 14) as $i) {
            CampusPlace::create(['title' => "Room {$i}", 'category' => 'Classroom', 'position' => $i]);
        }
        CampusPlace::create(['title' => 'Field', 'category' => 'Playground']);
        CampusPlace::create(['title' => 'Secret', 'category' => 'Office', 'published' => false]);

        $this->get('/campus-tour')->assertOk()->assertInertia(fn ($page) => $page->component('PublicCampusTour')
            ->has('rows.data', 12)->where('rows.total', 15)->where('categories.Classroom', 14)->missing('categories.Office'));
        $this->get('/campus-tour?category=Playground')->assertInertia(fn ($page) => $page->has('rows.data', 1));
        $this->get('/campus-tour?search=Secret')->assertInertia(fn ($page) => $page->has('rows.data', 0));
    }

    public function test_only_those_who_manage_the_website_can_change_it(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher)->post('/website-management/campus-tour', ['title' => 'x'])->assertForbidden();
        $this->actingAs($teacher)->get('/website-management/campus-tour')->assertForbidden();
    }
}
