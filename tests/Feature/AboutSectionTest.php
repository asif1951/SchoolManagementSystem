<?php

namespace Tests\Feature;

use App\Models\AboutSection;
use App\Models\User;
use App\Models\WebsiteAbout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AboutSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_office_adds_edits_and_deletes_a_section(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/website-management/about-us/sections', [
            'title' => 'Why choose us', 'body' => 'Small classes', 'position' => 1, 'published' => true,
            'photo' => UploadedFile::fake()->image('a.jpg', 1200, 800),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $section = AboutSection::firstOrFail();
        $photo = $section->photo;
        Storage::disk('public')->assertExists($photo);

        // an edit without a new file keeps the photo
        $this->actingAs($admin)->post("/website-management/about-us/sections/{$section->id}", ['title' => 'Why us', 'published' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame($photo, $section->fresh()->photo);

        $this->actingAs($admin)->post("/website-management/about-us/sections/{$section->id}", ['title' => 'Why us', 'published' => true, 'remove_photo' => true])
            ->assertSessionHasNoErrors();
        $this->assertNull($section->fresh()->photo);
        Storage::disk('public')->assertMissing($photo);

        $this->actingAs($admin)->delete("/website-management/about-us/sections/{$section->id}")->assertSessionHas('success');
        $this->assertSame(0, AboutSection::count());
    }

    public function test_the_office_list_is_filtered_and_paged_by_the_server(): void
    {
        foreach (range(1, 14) as $i) {
            AboutSection::create(['title' => "Section {$i}", 'position' => $i]);
        }
        AboutSection::create(['title' => 'Draft one', 'published' => false]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/website-management/about-us/sections')->assertOk()
            ->assertInertia(fn ($page) => $page->component('WebsiteManagement/AboutUs/ExtraSections')->has('rows.data', 12)->where('rows.total', 15));
        $this->actingAs($admin)->get('/website-management/about-us/sections?status=draft')->assertInertia(fn ($page) => $page->has('rows.data', 1));
        $this->actingAs($admin)->get('/website-management/about-us/sections?search=Section+14')->assertInertia(fn ($page) => $page->has('rows.data', 1));
    }

    public function test_the_public_page_shows_only_published_sections_in_order_and_paged(): void
    {
        foreach (range(1, 8) as $i) {
            AboutSection::create(['title' => "Section {$i}", 'position' => $i]);
        }
        AboutSection::create(['title' => 'Secret', 'published' => false]);

        $this->get('/about')->assertOk()->assertInertia(fn ($page) => $page->component('PublicAbout')
            ->has('sections.data', 6)->where('sections.total', 8)->where('sections.data.0.title', 'Section 1'));
        $this->get('/about?page=2')->assertInertia(fn ($page) => $page->has('sections.data', 2)->where('sections.data.0.title', 'Section 7'));
    }

    public function test_a_saved_about_text_is_on_the_public_page_at_once(): void
    {
        config(['cache.default' => 'database']);
        Cache::flush();
        $about = WebsiteAbout::create(['about_title' => 'Old title']);
        $this->get('/about')->assertInertia(fn ($page) => $page->where('about.title', 'Old title'));

        $about->update(['about_title' => 'New title']);
        $this->get('/about')->assertInertia(fn ($page) => $page->where('about.title', 'New title'));
    }

    public function test_the_main_content_is_the_first_tab_and_the_old_addresses_are_gone(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/website-management/about-us')->assertOk()
            ->assertInertia(fn ($page) => $page->component('WebsiteManagement/AboutUs/MainContent'));
        $this->actingAs($admin)->post('/website-management/about-us', ['about_title' => 'Our school'])
            ->assertRedirect('/website-management/about-us');

        // mission, vision and values belong to Vision & Mission: not on this form or page, and a save here leaves them be
        WebsiteAbout::current()->update(['mission' => 'Teach well']);
        $this->actingAs($admin)->get('/website-management/about-us')->assertInertia(fn ($page) => $page->missing('about.mission')->missing('about.vision')->missing('about.core_values'));
        $this->actingAs($admin)->post('/website-management/about-us', ['about_title' => 'Our school', 'mission' => '']);
        $this->assertSame('Teach well', WebsiteAbout::current()->mission);
        $this->get('/about')->assertInertia(fn ($page) => $page->missing('about.mission')->missing('about.vision')->missing('about.core_values'));

        $this->actingAs($admin)->get('/website-management/about-school')->assertNotFound();
        $this->actingAs($admin)->get('/website-management/about-sections')->assertNotFound();
    }

    public function test_only_those_who_manage_the_website_can_change_it(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher)->post('/website-management/about-us/sections', ['title' => 'x'])->assertForbidden();
        $this->actingAs($teacher)->get('/website-management/about-us/sections')->assertForbidden();
    }
}
