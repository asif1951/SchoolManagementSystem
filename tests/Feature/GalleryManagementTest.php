<?php

namespace Tests\Feature;

use App\Models\Gallery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class GalleryManagementTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    public function test_photos_are_added_with_or_without_a_title_edited_searched_and_deleted(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeUser(User::ROLE_ADMIN));
        $add = fn (string $file, array $more = []) => $this->post(route('galleries.store'), $more + ['image' => UploadedFile::fake()->image($file, 2400, 1600)])->assertSessionHasNoErrors();

        // several photos chosen together: one request
        $this->postJson(route('galleries.store'), ['images' => [UploadedFile::fake()->image('sports-day.jpg', 2400, 1600), UploadedFile::fake()->image('prize_giving.jpg', 600, 400)]])
            ->assertOk()->assertJson(['added' => 2]);
        $add('third.jpg', ['title' => 'Science fair']);
        $this->assertSame(['sports day', 'prize giving', 'Science fair'], Gallery::orderBy('id')->pluck('title')->all());

        $first = Gallery::orderBy('id')->first();
        [$width] = getimagesizefromstring(Storage::disk('public')->get($first->image));
        $this->assertSame(1920, $width);

        $this->get(route('galleries.index', ['search' => 'Science']))->assertInertia(fn (Assert $p) => $p->has('galleries.data', 1));

        $this->put(route('galleries.update', $first->id), ['title' => 'Annual sports'])->assertSessionHasNoErrors();
        $this->assertSame('Annual sports', $first->fresh()->title);

        $this->delete(route('galleries.destroy', $first->id));
        $this->assertNull($first->fresh());
        Storage::disk('public')->assertMissing($first->image);
    }
}
