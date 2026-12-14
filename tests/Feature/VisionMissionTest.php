<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebsiteAbout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VisionMissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_read_the_page_and_reading_writes_nothing(): void
    {
        $this->get('/vision-mission')->assertOk()->assertInertia(fn ($page) => $page->component('PublicVision')->where('content.vision', null));
        $this->assertSame(0, WebsiteAbout::count());
    }

    public function test_the_office_writes_it_with_a_photo_and_can_take_the_photo_away(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/website-management/vision-mission', [
            'vision' => 'To lead', 'mission' => "Teach well\nBe kind", 'core_values' => 'Honesty', 'photo' => UploadedFile::fake()->image('p.jpg', 3000, 2000),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $photo = WebsiteAbout::current()->vision_image;
        Storage::disk('public')->assertExists($photo);
        $this->get('/vision-mission')->assertInertia(fn ($page) => $page->where('content.vision', 'To lead')->where('content.photo', $photo));

        $this->actingAs($admin)->post('/website-management/vision-mission', ['vision' => 'To lead', 'remove_photo' => true])->assertSessionHasNoErrors();
        $this->assertNull(WebsiteAbout::current()->vision_image);
        Storage::disk('public')->assertMissing($photo);
    }

    public function test_only_those_who_manage_the_website_can_change_it(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher)->post('/website-management/vision-mission', ['vision' => 'x'])->assertForbidden();
    }
}
