<?php

namespace Tests\Feature;

use App\Models\LeaderMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChairmanTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_office_writes_the_message_and_the_website_shows_it(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->get('/honorable-chairman')->assertOk()->assertInertia(fn ($page) => $page->component('PublicChairman')->where('chairman', null));
        $this->assertNull(LeaderMessage::chairmanForHome());

        $this->actingAs($admin)->post('/website-management/chairman', [
            'name' => 'Abdul Karim', 'message' => 'Welcome to **our** school.', 'photo' => UploadedFile::fake()->image('c.png', 3000, 3600),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $m = LeaderMessage::firstOrFail();
        Storage::disk('public')->assertExists($m->photo);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($m->photo));
        $this->assertLessThanOrEqual(1200, max($w, $h));
        $this->get('/honorable-chairman')->assertInertia(fn ($page) => $page->where('chairman.name', 'Abdul Karim'));
        $this->assertSame('Welcome to our school.', LeaderMessage::chairmanForHome()['excerpt']);

        $this->actingAs($admin)->post('/website-management/chairman', ['name' => 'Abdul Karim', 'remove_photo' => true])->assertSessionHasNoErrors();
        $this->assertNull(LeaderMessage::firstOrFail()->photo);
        Storage::disk('public')->assertMissing($m->photo);
        $this->assertSame(1, LeaderMessage::count());
    }

    public function test_only_those_who_manage_the_website_can_change_it(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher)->post('/website-management/chairman', ['name' => 'x'])->assertForbidden();
    }
}
