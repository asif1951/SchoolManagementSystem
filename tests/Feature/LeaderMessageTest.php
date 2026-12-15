<?php

namespace Tests\Feature;

use App\Models\LeaderMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeaderMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_office_writes_the_message_and_the_website_shows_it(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->get('/honorable-chairman')->assertOk()->assertInertia(fn ($page) => $page->component('PublicLeader')->where('leader', null));
        $this->assertNull((LeaderMessage::forHome()['chairman'] ?? null));

        $this->actingAs($admin)->post('/website-management/chairman', [
            'name' => 'Abdul Karim', 'message' => 'Welcome to **our** school.', 'photo' => UploadedFile::fake()->image('c.png', 3000, 3600),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $m = LeaderMessage::firstOrFail();
        Storage::disk('public')->assertExists($m->photo);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($m->photo));
        $this->assertLessThanOrEqual(1200, max($w, $h));
        $this->get('/honorable-chairman')->assertInertia(fn ($page) => $page->where('leader.name', 'Abdul Karim'));
        $this->assertSame('Welcome to our school.', LeaderMessage::forHome()['chairman']['excerpt']);

        $this->actingAs($admin)->post('/website-management/chairman', ['name' => 'Abdul Karim', 'remove_photo' => true])->assertSessionHasNoErrors();
        $this->assertNull(LeaderMessage::firstOrFail()->photo);
        Storage::disk('public')->assertMissing($m->photo);
        $this->assertSame(1, LeaderMessage::count());
    }

    public function test_the_principal_has_a_page_of_its_own_and_does_not_mix_with_the_chairman(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->get('/our-principal')->assertOk()->assertInertia(fn ($page) => $page->component('PublicLeader')->where('leader', null)->where('kind.person', 'Principal'));
        $this->actingAs($admin)->get('/website-management/principal')->assertOk();

        $this->actingAs($admin)->post('/website-management/chairman', ['name' => 'Abdul Karim'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/website-management/principal', ['name' => 'Rahela Begum', 'designation' => 'Principal', 'message' => 'Our **students** come first.'])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(2, LeaderMessage::count());
        $this->get('/our-principal')->assertInertia(fn ($page) => $page->where('leader.name', 'Rahela Begum'));
        $this->get('/honorable-chairman')->assertInertia(fn ($page) => $page->where('leader.name', 'Abdul Karim'));
        $this->get('/')->assertInertia(fn ($page) => $page->where('leaders.principal.excerpt', 'Our students come first.')->where('leaders.chairman.name', 'Abdul Karim'));

        $this->actingAs($admin)->post('/website-management/principal', ['message' => 'x'])->assertSessionHasErrors('name');
    }

    public function test_only_those_who_manage_the_website_can_change_it(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher)->post('/website-management/chairman', ['name' => 'x'])->assertForbidden();
    }
}
