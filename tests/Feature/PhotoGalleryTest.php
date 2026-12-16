<?php

namespace Tests\Feature;

use App\Models\Gallery;
use App\Models\GalleryAlbum;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class PhotoGalleryTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    public function test_the_public_gallery_shows_albums_searched_and_paged_on_the_server(): void
    {
        foreach (range(1, 14) as $n) {
            Gallery::create(['title' => 'p', 'image' => "galleries/{$n}.webp", 'album_id' => GalleryAlbum::idFor("Event {$n}")]);
        }
        GalleryAlbum::create(['name' => 'Empty one']);
        Gallery::create(['title' => 'loose', 'image' => 'galleries/loose.webp']);
        $id = GalleryAlbum::idFor('Event 14');
        foreach (range(1, 25) as $n) {
            Gallery::create(['title' => 'p', 'image' => "galleries/more{$n}.webp", 'album_id' => $id]);
        }

        $this->get(route('photo-gallery'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('PublicGallery')
            ->has('rows.data', 12)->where('rows.total', 14)->where('rows.data.0.title', 'Event 14')
            ->where('rows.data.0.count', 26)->where('rows.data.0.image', 'galleries/more25.webp')->where('other.count', 1));
        $this->get(route('photo-gallery', ['page' => 2]))->assertInertia(fn (Assert $p) => $p->has('rows.data', 2));
        $this->get(route('photo-gallery', ['search' => 'Event 7']))->assertInertia(fn (Assert $p) => $p->where('rows.total', 1)->where('other', null));

        $this->get(route('photo-gallery.show', $id))->assertOk()->assertInertia(fn (Assert $p) => $p->component('PublicGalleryAlbum')->has('rows.data', 24)->where('rows.total', 26));
        $this->get(route('photo-gallery.show', 0))->assertInertia(fn (Assert $p) => $p->where('rows.total', 1)->where('rows.data.0.title', 'loose'));
        $this->get(route('photo-gallery.show', 99999))->assertNotFound();
    }

    public function test_the_office_puts_photos_in_an_album_filters_renames_and_deletes_it(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $photo = fn () => UploadedFile::fake()->image('a.jpg', 600, 400);

        $this->postJson(route('galleries.store'), ['album' => 'Science fair', 'images' => [$photo(), $photo()]])->assertOk();
        $this->postJson(route('galleries.store'), ['images' => [$photo()]])->assertOk();
        $album = GalleryAlbum::firstOrFail();
        $this->assertSame(2, $album->photos()->count());

        $this->get(route('galleries.index', ['search' => 'Science']))->assertInertia(fn (Assert $p) => $p->has('rows.data', 1)->where('rows.data.0.count', 2)->where('other', null));
        $this->getJson(route('galleries.albums.photos', $album->id))->assertOk()->assertJsonCount(2, 'photos');

        $loose = Gallery::whereNull('album_id')->firstOrFail();
        $this->put(route('galleries.update', $loose->id), ['title' => 'x', 'album' => 'Science fair'])->assertSessionHasNoErrors();
        $this->assertSame(3, $album->photos()->count());

        $this->put(route('galleries.albums.update', $album->id), ['name' => 'Science fair 2026'])->assertSessionHasNoErrors();
        $this->assertSame('Science fair 2026', $album->fresh()->name);

        // a photo of another album cannot be removed through this one
        $other = Gallery::create(['title' => 'o', 'image' => 'galleries/o.webp']);
        $one = $album->photos()->firstOrFail();
        $this->deleteJson(route('galleries.albums.photos.remove', $album->id), ['ids' => [$one->id, $other->id]])->assertOk();
        $this->assertNull($one->fresh());
        $this->assertNotNull($other->fresh());
        Storage::disk('public')->assertMissing($one->image);

        $rest = $album->photos()->pluck('image')->all();
        $this->delete(route('galleries.albums.destroy', $album->id));
        $this->assertSame(0, GalleryAlbum::count());
        $this->assertSame(1, Gallery::count());
        Storage::disk('public')->assertMissing($rest);
    }
}
