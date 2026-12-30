<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebsiteDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The pages of the website's Information menu, and their screen under Website Management. */
class WebsiteDocumentTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/website-management/information/nationalization';

    public function test_every_information_page_opens(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (array_keys(WebsiteDocument::KINDS) as $kind) {
            $this->get("/{$kind}")->assertOk()->assertInertia(fn ($p) => $p->component('PublicDocuments')->where('kind', $kind));
            $section = ['information' => 'information', 'admission' => 'admission-pages', 'academic' => 'academic-pages', 'student' => 'student-pages', 'result' => 'result-pages'][WebsiteDocument::groupOf($kind)];
            $this->actingAs($admin)->get("/website-management/{$section}/{$kind}")->assertOk();
        }
    }

    public function test_a_document_stays_on_its_own_page_and_only_published_ones_are_public(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $data = ['title' => 'Gazette', 'published' => true];

        $this->actingAs($admin)->post(self::URL, $data)->assertSessionHasErrors('attachment');
        $this->actingAs($admin)->post(self::URL, $data + ['attachment' => UploadedFile::fake()->create('gazette.pdf', 100, 'application/pdf')])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $document = WebsiteDocument::firstOrFail();
        Storage::disk('public')->assertExists($document->file);
        $this->get('/nationalization')->assertInertia(fn ($p) => $p->where('rows.total', 1));
        $this->get('/citizen-charter')->assertInertia(fn ($p) => $p->where('rows.total', 0));

        // not reachable through another page's address
        $this->actingAs($admin)->delete("/website-management/information/citizen-charter/{$document->id}")->assertNotFound();

        // saved again without a new file: the old one stays
        $this->actingAs($admin)->post(self::URL . "/{$document->id}", ['title' => 'Order', 'published' => false])->assertSessionHasNoErrors();
        $this->assertSame($document->file, $document->fresh()->file);
        $this->get('/nationalization')->assertInertia(fn ($p) => $p->where('rows.total', 0));
        $this->actingAs($admin)->get(self::URL . '?status=draft&search=Ord')->assertInertia(fn ($p) => $p->where('rows.total', 1));

        $this->actingAs($admin)->delete(self::URL . "/{$document->id}")->assertSessionHas('success');
        Storage::disk('public')->assertMissing($document->file);
    }

    public function test_only_those_who_manage_the_website_can_change_documents(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);

        $this->actingAs($teacher)->get(self::URL)->assertForbidden();
        $this->actingAs($teacher)->post(self::URL, ['title' => 'x'])->assertForbidden();
    }

    public function test_an_admission_page_can_be_written_without_a_file(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $url = '/website-management/admission-pages/how-to-apply';

        $this->actingAs($admin)->post($url, ['title' => 'Steps', 'body' => 'Fill in the form.', 'published' => true])->assertSessionHasNoErrors();
        $this->get('/how-to-apply')->assertInertia(fn ($p) => $p->where('rows.data.0.body', 'Fill in the form.')->where('rows.data.0.file', null));
        $this->actingAs($admin)->get($url)->assertInertia(fn ($p) => $p->where('group', 'admission')->where('rows.total', 1));
        $this->get('/why-study-here')->assertOk()->assertInertia(fn ($p) => $p->component('PublicWhyStudy')->has('reasons', 3));
    }
}
