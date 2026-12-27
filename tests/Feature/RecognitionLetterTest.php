<?php

namespace Tests\Feature;

use App\Models\RecognitionLetter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Information → Teaching Permission & Recognition Letter, and its screen under Website Management. */
class RecognitionLetterTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/website-management/teaching-permission';

    public function test_the_office_adds_a_letter_and_only_published_ones_are_public(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $data = ['title' => 'Recognition letter', 'published' => true];

        $this->actingAs($admin)->post(self::URL, $data)->assertSessionHasErrors('attachment');
        $this->actingAs($admin)->post(self::URL, $data + ['attachment' => UploadedFile::fake()->create('letter.pdf', 100, 'application/pdf')])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $letter = RecognitionLetter::firstOrFail();
        Storage::disk('public')->assertExists($letter->file);
        $this->get('/teaching-permission')->assertOk()->assertInertia(fn ($p) => $p->component('PublicRecognition')->where('rows.total', 1));

        // saved again without a new file: the old one stays
        $this->actingAs($admin)->post(self::URL . "/{$letter->id}", ['title' => 'Permission', 'published' => false])->assertSessionHasNoErrors();
        $this->assertSame($letter->file, $letter->fresh()->file);
        $this->get('/teaching-permission')->assertInertia(fn ($p) => $p->where('rows.total', 0));
        $this->actingAs($admin)->get(self::URL . '?status=draft&search=Perm')->assertInertia(fn ($p) => $p->where('rows.total', 1));

        $this->actingAs($admin)->delete(self::URL . "/{$letter->id}")->assertSessionHas('success');
        Storage::disk('public')->assertMissing($letter->file);
    }

    public function test_only_those_who_manage_the_website_can_change_letters(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)->get(self::URL)->assertForbidden();
        $this->actingAs($teacher)->post(self::URL, ['title' => 'x'])->assertForbidden();
    }
}
