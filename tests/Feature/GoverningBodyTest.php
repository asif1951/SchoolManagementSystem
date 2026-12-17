<?php

namespace Tests\Feature;

use App\Models\FounderDonor;
use App\Models\GoverningMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GoverningBodyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_office_adds_edits_and_deletes_a_member_without_touching_the_founders(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        FounderDonor::create(['name' => 'A founder', 'category' => 'Founder']);
        $url = '/website-management/governing-body';

        $this->actingAs($admin)->post($url, [
            'name' => 'Abdul Karim', 'category' => 'Chairman', 'published' => true,
            'photo' => UploadedFile::fake()->image('a.jpg', 1200, 1200),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $member = GoverningMember::firstOrFail();
        $photo = $member->photo;
        $this->assertStringStartsWith('website/governing/', $photo);

        $this->actingAs($admin)->post("{$url}/{$member->id}", ['name' => 'Abdul Karim', 'category' => 'Member Secretary', 'published' => true])->assertSessionHasNoErrors();
        $this->assertSame('Member Secretary', $member->fresh()->category);

        $this->actingAs($admin)->delete("{$url}/{$member->id}")->assertSessionHas('success');
        Storage::disk('public')->assertMissing($photo);
        $this->assertSame(0, GoverningMember::count());
        $this->assertSame(1, FounderDonor::count());
    }

    public function test_both_lists_are_filtered_and_paged_by_the_server(): void
    {
        foreach (range(1, 14) as $i) {
            GoverningMember::create(['name' => "Member {$i}", 'category' => 'Member', 'position' => $i]);
        }
        GoverningMember::create(['name' => 'The Chair', 'category' => 'Chairman']);
        GoverningMember::create(['name' => 'Secret', 'category' => 'Other', 'published' => false]);

        $this->get('/governing-body')->assertOk()->assertInertia(fn ($p) => $p->component('PublicFounders')->where('list.title', 'Governing Body')
            ->has('rows.data', 12)->where('rows.total', 15)->where('categories.Member', 14)->missing('categories.Other'));
        $this->get('/governing-body?category=Chairman')->assertInertia(fn ($p) => $p->has('rows.data', 1));
        $this->get('/governing-body?search=Secret')->assertInertia(fn ($p) => $p->has('rows.data', 0));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/website-management/governing-body')->assertOk()
            ->assertInertia(fn ($p) => $p->where('list.route', 'governing-body')->has('rows.data', 12)->where('rows.total', 16));
        $this->actingAs($admin)->get('/website-management/governing-body?status=draft')->assertInertia(fn ($p) => $p->has('rows.data', 1));
    }

    public function test_only_those_who_manage_the_website_can_change_it(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher)->post('/website-management/governing-body', ['name' => 'x'])->assertForbidden();
        $this->actingAs($teacher)->get('/website-management/governing-body')->assertForbidden();
    }
}
