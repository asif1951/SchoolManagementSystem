<?php

namespace Tests\Feature;

use App\Models\FacilityItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The pages of the website's Facilities menu, and their screen under Website Management. */
class FacilityPagesTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/website-management/facilities/ict-lab';

    public function test_every_facility_page_opens(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (array_keys(FacilityItem::KINDS) as $kind) {
            $this->get("/facilities/{$kind}")->assertOk()->assertInertia(fn ($p) => $p->component('PublicFacility')->where('kind', $kind));
            $this->actingAs($admin)->get("/website-management/facilities/{$kind}")->assertOk();
        }
    }

    public function test_the_office_manages_an_entry_and_its_photos(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(self::URL, ['title' => 'Computer lab', 'published' => true, 'photos' => [UploadedFile::fake()->image('lab.jpg', 800, 600)]])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $item = FacilityItem::firstOrFail();
        Storage::disk('public')->assertExists($item->photos[0]);
        $this->get('/facilities/ict-lab')->assertInertia(fn ($p) => $p->where('rows.total', 1));
        $this->get('/facilities/hostel')->assertInertia(fn ($p) => $p->where('rows.total', 0));

        // an entry without pictures still gives the screen a list of them
        FacilityItem::create(['kind' => 'transport', 'title' => 'Bus', 'published' => true]);
        $this->actingAs($admin)->get('/website-management/facilities/transport')->assertInertia(fn ($p) => $p->where('rows.data.0.photos', []));

        // not reachable through another page's address
        $this->actingAs($admin)->delete("/website-management/facilities/hostel/{$item->id}")->assertNotFound();

        $this->actingAs($admin)->post(self::URL . "/{$item->id}", ['title' => 'Lab', 'published' => false, 'keep' => $item->photos])->assertSessionHasNoErrors();
        $this->assertSame($item->photos, $item->fresh()->photos);
        $this->get('/facilities/ict-lab')->assertInertia(fn ($p) => $p->where('rows.total', 0));
        $this->actingAs($admin)->get(self::URL . '?status=draft&search=Lab')->assertInertia(fn ($p) => $p->where('rows.total', 1));

        $this->actingAs($admin)->delete(self::URL . "/{$item->id}")->assertSessionHas('success');
        Storage::disk('public')->assertMissing($item->photos[0]);
    }

    public function test_only_those_who_manage_the_website_can_change_entries(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)->get(self::URL)->assertForbidden();
        $this->actingAs($teacher)->post(self::URL, ['title' => 'x'])->assertForbidden();
    }
}
