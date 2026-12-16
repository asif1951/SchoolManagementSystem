<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebsiteAbout;
use App\Models\WebsiteHero;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class HomePagePhotosTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_slider_photos_are_added_changed_ordered_captioned_and_removed_with_one_save(): void
    {
        $photo = fn () => UploadedFile::fake()->image('big.jpg', 4000, 3000);
        $save = fn (array $slides) => $this->post(route('website-management.home-page.slides.save'), ['slides' => $slides]);
        $this->actingAs($this->makeUser(User::ROLE_TEACHER));
        $save([['photo' => $photo()]])->assertForbidden();

        $this->get('/')->assertOk();                  // fills the home page's cache
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $save([['photo' => $photo()], ['photo' => $photo()], ['photo' => $photo()]])->assertSessionHasNoErrors();

        [$one, $two, $three] = array_column(WebsiteHero::current()->slides, 'path');
        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($one));
        $this->assertSame([1920, 1440], [$width, $height]);
        // shown at once, not when the cache runs out
        $this->get('/')->assertInertia(fn (Assert $p) => $p->has('hero.slides', 3));

        // in one save: the second goes first with a caption, the first is changed for another photo, the third is deleted
        $save([['path' => $two, 'caption' => 'Sports day'], ['photo' => $photo()], ['path' => 'website/logo/other.png']])->assertSessionHasNoErrors();
        $hero = WebsiteHero::current();
        $this->assertCount(2, $hero->slides);
        $this->assertSame(['path' => $two, 'caption' => 'Sports day'], $hero->slides[0]);
        $this->assertNotContains($hero->slides[1]['path'], [$one, $two, $three]);
        $this->assertSame($two, $hero->hero_image);
        Storage::disk('public')->assertMissing([$one, $three]);
        Storage::disk('public')->assertExists($two);

        $save([])->assertSessionHasNoErrors();
        $this->assertNull(WebsiteHero::current()->slides);
        $this->assertNull(WebsiteHero::current()->hero_image);
    }

    public function test_the_photo_of_the_older_form_is_the_first_slide(): void
    {
        WebsiteHero::create(['hero_title' => 'Our school', 'hero_image' => 'website/hero/old.jpg']);
        $this->actingAs($this->makeUser(User::ROLE_ADMIN))->get(route('website-management.home-page'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('WebsiteManagement/HomePage')->where('slides.0.path', 'website/hero/old.jpg')->where('slides.0.caption', 'Our school'));
    }

    public function test_the_welcome_photo_is_set_replaced_and_removed(): void
    {
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $set = fn () => $this->post(route('website-management.home-page.welcome.set'), ['photo' => UploadedFile::fake()->image('w.jpg', 800, 600)])->assertSessionHasNoErrors();
        $set();
        $first = WebsiteAbout::current()->about_image;
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('about.image', $first));
        $set();
        Storage::disk('public')->assertMissing($first);
        $this->delete(route('website-management.home-page.welcome.remove'));
        $this->assertNull(WebsiteAbout::current()->about_image);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('about.image', null));
    }
}
