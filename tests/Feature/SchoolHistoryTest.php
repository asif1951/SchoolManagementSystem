<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebsiteAbout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SchoolHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_office_writes_the_history_and_the_website_shows_it(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->get('/history')->assertOk()->assertInertia(fn ($p) => $p->component('PublicHistory')->where('content.history', null));

        $this->actingAs($admin)->post('/website-management/history', ['history' => 'Founded in 2009.', 'photo' => UploadedFile::fake()->image('a.jpg', 1200, 800)])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $photo = WebsiteAbout::current()->history_image;
        Storage::disk('public')->assertExists($photo);

        $this->get('/history')->assertInertia(fn ($p) => $p->where('content.history', 'Founded in 2009.')->where('content.photo', $photo));

        $this->actingAs($admin)->post('/website-management/history', ['history' => 'Founded in 2009.', 'remove_photo' => true])->assertSessionHasNoErrors();
        $this->assertNull(WebsiteAbout::current()->history_image);
        Storage::disk('public')->assertMissing($photo);
    }

    public function test_the_history_is_no_longer_part_of_about_us(): void
    {
        WebsiteAbout::create(['about_title' => 'Our school', 'school_history' => 'Founded in 2009.']);
        $this->get('/about')->assertInertia(fn ($p) => $p->missing('about.history'));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/website-management/about-us')->assertInertia(fn ($p) => $p->missing('about.school_history'));
        $this->actingAs($admin)->post('/website-management/about-us', ['about_title' => 'Our school', 'school_history' => '']);
        $this->assertSame('Founded in 2009.', WebsiteAbout::current()->school_history);
    }

    public function test_only_those_who_manage_the_website_can_change_it(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher)->post('/website-management/history', ['history' => 'x'])->assertForbidden();
        $this->actingAs($teacher)->get('/website-management/history')->assertForbidden();
    }
}
