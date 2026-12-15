<?php

namespace Tests\Feature;

use App\Models\Notice;
use App\Models\Translation;
use App\Models\User;
use App\Models\WebsiteAbout;
use App\Services\Translator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TranslationTest extends TestCase
{
    use RefreshDatabase;

    private function google(): void
    {
        config(['services.translate.enabled' => true]);
        // "bn:" before the words stands for the Bangla of them
        Http::fake(['translate.googleapis.com/*' => fn ($request) => Http::response([[['bn:' . $request['q'], $request['q']]]])]);
    }

    public function test_marks_lines_and_tables_keep_their_shape(): void
    {
        $text = "**Our school**\n\nName | Year\nhttps://example.test\nবাংলা লেখা";

        $this->assertSame(['Our school', 'Name', 'Year'], Translator::segments($text));
        $this->assertSame(
            "**ক**\n\nখ | গ\nhttps://example.test\nবাংলা লেখা",
            Translator::apply($text, ['Our school' => 'ক', 'Name' => 'খ', 'Year' => 'গ'])
        );
    }

    public function test_figures_turn_bangla_but_addresses_keep_theirs(): void
    {
        $this->assertSame('মেলা ২০২৬ info2@school.test www.a1.test As1f 2024kk', Translator::digits('মেলা 2026 info2@school.test www.a1.test As1f 2024kk'));
    }

    public function test_every_written_field_is_translated_and_the_technical_ones_are_not(): void
    {
        $this->google();
        \Illuminate\Support\Facades\Route::middleware('web', 'bangla')->get('/_probe', fn () => \Inertia\Inertia::render('X', [
            'note' => 'Hello world', 'speech' => ['Good morning'], 'url' => 'https://a.test/Hello World', 'status' => 'Published',
            'kind' => 'new', 'photo' => 'website/a/Cover Photo.webp', 'when' => '2026-10-15', 'tags' => ['update'], 'category' => 'Campus',
        ]));
        $version = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $ask = fn () => $this->withUnencryptedCookie('publicLang', 'bn')->get('/_probe', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version]);

        $ask();   // the first visit writes down what is new; the service answers after it
        $ask()->assertJsonPath('props.note', 'bn:Hello world')->assertJsonPath('props.speech.0', 'bn:Good morning')
            ->assertJsonPath('props.url', 'https://a.test/Hello World')->assertJsonPath('props.status', 'Published')
            ->assertJsonPath('props.kind', 'new')->assertJsonPath('props.photo', 'website/a/Cover Photo.webp')
            ->assertJsonPath('props.when', '2026-10-15')->assertJsonPath('props.tags.0', 'update')->assertJsonPath('props.category', 'Campus');
    }

    public function test_a_full_bangla_page_still_carries_the_route_list(): void
    {
        $this->withUnencryptedCookie('publicLang', 'bn')->get('/')->assertOk()->assertSee('const Ziggy', false);
    }

    public function test_the_reload_of_the_button_is_translated_too(): void
    {
        $this->google();
        WebsiteAbout::create(['about_description' => 'A good school.']);
        Translator::fill();
        $version = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        $this->withUnencryptedCookie('publicLang', 'bn')->get('/', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version])
            ->assertOk()->assertJsonPath('props.about.description', 'bn:A good school.');
    }

    public function test_only_a_bng_visitor_gets_bangla(): void
    {
        $this->google();
        WebsiteAbout::create(['about_description' => 'A good school.']);
        Notice::create(['title' => 'Exam starts', 'status' => 'published', 'notice_date' => now()->toDateString()]);

        $this->get('/')->assertInertia(fn ($page) => $page->where('about.description', 'A good school.')->where('notices.data.0.title', 'Exam starts'));

        // the first visit collects what nothing has saved (a fallback school name, say); by the next it is there
        $this->withUnencryptedCookie('publicLang', 'bn')->get('/');
        $this->withUnencryptedCookie('publicLang', 'bn')->get('/')->assertInertia(fn ($page) => $page
            ->where('about.description', 'bn:A good school.')
            ->where('notices.data.0.title', 'bn:Exam starts')
            ->where('latestNotices.0.title', 'bn:Exam starts')
            ->missing('translationPending'));
    }

    public function test_what_is_not_translated_yet_is_shown_as_written_and_fetched_afterwards(): void
    {
        $about = WebsiteAbout::create(['about_description' => 'A good school.']); // no service yet
        $this->google();

        $this->withUnencryptedCookie('publicLang', 'bn')->get('/')->assertInertia(fn ($page) => $page
            ->where('about.description', 'A good school.')->where('translationPending', true));

        $this->assertSame('bn:A good school.', Translation::where('source', $about->about_description)->value('bn'));
    }

    public function test_the_office_correction_wins_and_can_be_searched(): void
    {
        $this->google();
        WebsiteAbout::create(['about_description' => 'A good school.']);
        Translator::fill();
        $row = Translation::where('source', 'A good school.')->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin)->put("/website-management/translations/{$row->id}", ['bn' => 'একটি ভালো বিদ্যালয়।'])->assertSessionHasNoErrors();
        Translator::fill();

        $this->assertSame('একটি ভালো বিদ্যালয়।', $row->fresh()->bn);
        $this->assertSame(['A good school.'], Translator::sourcesLike('ভালো'));
        $this->actingAs($admin)->get('/website-management/translations?status=manual')->assertInertia(fn ($page) => $page->has('rows.data', 1));
    }

    public function test_the_translation_screen_is_for_the_website_office_only(): void
    {
        $user = User::factory()->create(['role' => 'user', 'status' => 'active']);

        $this->actingAs($user)->get('/website-management/translations')->assertForbidden();
    }

    public function test_the_browser_of_the_office_can_hand_in_the_bangla_without_replacing_corrections(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $waiting = Translation::create(['hash' => sha1('Hello'), 'source' => 'Hello']);
        $own = Translation::create(['hash' => sha1('Bye'), 'source' => 'Bye', 'bn' => 'আমার', 'manual' => true]);

        $this->actingAs($user)->getJson(route('website-management.translations.pending'))->assertOk()->assertJsonCount(1)->assertJsonPath('0.source', 'Hello');
        $this->actingAs($user)->postJson(route('website-management.translations.fill'), ['items' => [['id' => $waiting->id, 'bn' => 'নমস্কার'], ['id' => $own->id, 'bn' => 'অন্য']]])
            ->assertOk()->assertJsonPath('saved', 1)->assertJsonPath('left', 0);

        $this->assertSame('নমস্কার', $waiting->fresh()->bn);
        $this->assertSame('আমার', $own->fresh()->bn);
    }

    public function test_a_line_that_failed_is_asked_for_again_later_never_given_up(): void
    {
        config(['services.translate.enabled' => true]);
        $row = Translation::create(['hash' => sha1('Hello'), 'source' => 'Hello', 'tries' => 9, 'tried_at' => now()->subHours(7)]);
        Http::fake(['*' => Http::response([[['নমস্কার', 'Hello']]])]);

        $this->assertSame(1, Translator::fill());
        $this->assertSame('নমস্কার', $row->fresh()->bn);
    }

    public function test_a_service_that_does_not_answer_leaves_the_page_in_english(): void
    {
        config(['services.translate.enabled' => true]);
        Http::fake(['*' => Http::response('', 500)]);
        WebsiteAbout::create(['about_description' => 'A good school.']);

        $this->withUnencryptedCookie('publicLang', 'bn')->get('/')->assertOk()
            ->assertInertia(fn ($page) => $page->where('about.description', 'A good school.'));
    }
}
