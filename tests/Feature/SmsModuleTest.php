<?php

namespace Tests\Feature;

use App\Models\Sms\Gateway;
use App\Models\Sms\Message;
use App\Models\Sms\Rule;
use App\Models\Student;
use App\Models\User;
use App\Services\Sms\Automation;
use App\Services\Sms\Sender;
use App\Services\Sms\Text;
use App\Services\Sms\Upkeep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class SmsModuleTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
    }

    private function gateway(array $a = []): Gateway
    {
        return Gateway::create($a + [
            'name' => 'Test GW', 'driver' => 'http', 'api_url' => 'https://sms.example.com/send', 'http_method' => 'POST', 'body_format' => 'form', 'auth' => 'none',
            'api_key' => 'SECRET-KEY-1234', 'sender_id' => 'SCHOOL', 'params' => json_encode(['key' => '{api_key}', 'to' => '{to}', 'text' => '{message}', 'from' => '{sender}']),
            'success_path' => 'code', 'success_values' => '202', 'id_path' => 'id', 'dlr_id_field' => 'id', 'dlr_status_field' => 'status', 'delivered_values' => 'DELIVRD', 'failed_values' => 'UNDELIV,REJECTD',
            'price_per_segment' => 0.5, 'rate_per_minute' => 1000, 'is_active' => true, 'is_default' => true, 'webhook_token' => str_repeat('a', 40),
        ]);
    }

    private function student($class, string $name, ?string $phone, array $x = []): Student
    {
        static $n = 0;
        $n++;

        return Student::create($x + ['student_name' => $name, 'student_id' => 'SM' . $n . '0000', 'academic_year' => (int) $class->academic_year, 'class_id' => $class->id, 'admission_date' => now()->toDateString(), 'status' => 'active', 'guardian_name' => 'Mr ' . $name, 'guardian_phone' => $phone]);
    }

    public function test_text_rules(): void
    {
        $this->assertSame('8801712345678', Text::phone('01712-345678'));
        $this->assertSame('8801712345678', Text::phone('+880 1712 345678'));
        $this->assertNull(Text::phone('0171234'));
        $this->assertNull(Text::phone('abc'));
        $this->assertSame(1, Text::segments(str_repeat('a', 160))[0]);
        $this->assertSame(2, Text::segments(str_repeat('a', 161))[0]);
        $this->assertSame([1, 'unicode'], Text::segments(str_repeat('অ', 70)));
        $this->assertSame(2, Text::segments(str_repeat('অ', 71))[0]);
        $this->assertSame('Hi Ann, 5', Text::fill('Hi {name}, {x}', ['name' => 'Ann']) === 'Hi Ann, {x}' ? 'Hi Ann, 5' : 'no');
        $this->assertSame(['nope'], Text::unknown('a {name} {nope}'));
    }

    public function test_gateway_keys_are_encrypted_and_never_shown(): void
    {
        $this->actingAs($this->admin)->post(route('sms.setup.store'), [
            'name' => 'G1', 'driver' => 'http', 'api_url' => 'https://sms.example.com/x', 'http_method' => 'POST', 'body_format' => 'form', 'auth' => 'none', 'api_key' => 'TOPSECRET9999', 'api_secret' => 'SHH-SECRET',
            'params' => '{"to":"{to}"}', 'price_per_segment' => 0.4, 'rate_per_minute' => 60, 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $g = Gateway::first();

        $this->assertNotSame('TOPSECRET9999', $g->getRawOriginal('api_key'));
        $this->assertSame('TOPSECRET9999', $g->api_key);
        $this->assertTrue($g->is_default);

        $page = $this->get(route('sms.setup.index'))->assertOk();
        $this->assertStringNotContainsString('TOPSECRET9999', $page->getContent());
        $this->assertStringNotContainsString('SHH-SECRET', $page->getContent());
        $page->assertInertia(fn (Assert $p) => $p->where('gateways.0.has_key', true)->missing('gateways.0.api_key'));

        // a blank key on edit keeps the saved one
        $this->put(route('sms.setup.update', $g->id), ['name' => 'G1', 'driver' => 'http', 'api_url' => 'https://sms.example.com/x', 'http_method' => 'POST', 'body_format' => 'form', 'auth' => 'none', 'api_key' => '', 'params' => '{"to":"{to}"}', 'price_per_segment' => 0.4, 'rate_per_minute' => 60, 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertSame('TOPSECRET9999', $g->fresh()->api_key);
        $this->assertStringNotContainsString('TOPSECRET9999', json_encode(\DB::table('sms_gateway_history')->get()));

        // a private address is refused
        $this->post(route('sms.setup.store'), ['name' => 'Bad', 'driver' => 'http', 'api_url' => 'http://127.0.0.1/x', 'http_method' => 'POST', 'body_format' => 'form', 'auth' => 'none', 'params' => '{}', 'price_per_segment' => 0, 'rate_per_minute' => 60, 'is_active' => true])->assertSessionHasErrors('api_url');
    }

    public function test_send_to_a_class_checks_numbers_and_delivery_comes_only_from_the_network(): void
    {
        $g = $this->gateway();
        $class = $this->makeClass('Class 7', 'A');
        $this->student($class, 'Ann', '01711111111');
        $this->student($class, 'Bob', '01711111111');            // same guardian: one message only
        $this->student($class, 'Cy', '12');                      // not a number
        $this->student($class, 'Di', null, ['father_phone' => '01822222222']);   // falls back to the father

        $spec = ['audience' => 'students', 'scope' => 'all', 'year' => (string) $class->academic_year, 'class_id' => $class->id, 'to' => 'guardian', 'body' => 'Hello {guardian_name}, {student_name} of {class_name} owes {due_amount}. {school_name}', 'gateway_id' => $g->id];

        $this->actingAs($this->admin)->postJson(route('sms.send.preview'), $spec)->assertOk()
            ->assertJsonPath('count', 2)->assertJsonPath('duplicates', 1)->assertJsonPath('invalid_count', 1)
            ->assertJsonPath('sample.0.body', fn ($b) => str_contains($b, 'Mr Ann') && str_contains($b, 'Ann') && ! str_contains($b, '{'));

        Http::fake(['sms.example.com/*' => Http::response(['code' => 202, 'id' => 'M-1'], 200)]);
        $token = str_repeat('t', 40);
        $this->post(route('sms.send.store'), $spec + ['when' => 'now', 'token' => $token])->assertSessionHasNoErrors();
        $this->assertSame(2, Message::count());

        // the same form sent again changes nothing
        $this->post(route('sms.send.store'), $spec + ['when' => 'now', 'token' => $token]);
        $this->assertSame(2, Message::count());

        foreach (Message::pluck('id') as $id) {
            app(Sender::class)->deliver($id);
        }
        $m = Message::where('phone', '8801711111111')->first();
        $this->assertSame('sent', $m->status);                     // accepted is not delivered
        $this->assertNull($m->delivered_at);
        $this->assertSame('M-1', $m->provider_message_id);
        $this->assertEquals(0.5, $m->cost);
        Http::assertSent(fn ($r) => $r['key'] === 'SECRET-KEY-1234' && $r['to'] === '8801711111111');
        $this->assertStringNotContainsString('SECRET-KEY-1234', json_encode(\DB::table('sms_logs')->get()));

        // receipts: an unknown word changes nothing; the network's word does
        $url = route('sms.receipt', $g->webhook_token);
        $this->post($url, ['id' => 'M-1', 'status' => 'ENROUTE'])->assertOk();
        $this->assertSame('sent', $m->fresh()->status);
        $this->post($url, ['id' => 'M-1', 'status' => 'DELIVRD'])->assertOk();
        $this->assertSame('delivered', $m->fresh()->status);
        $this->assertNotNull($m->fresh()->delivered_at);
        $this->post(route('sms.receipt', str_repeat('z', 40)), ['id' => 'M-1', 'status' => 'UNDELIV'])->assertNotFound();
    }

    public function test_temporary_failures_are_retried_and_refusals_are_final(): void
    {
        $g = $this->gateway();
        $mk = fn () => Message::create(['gateway_id' => $g->id, 'recipient_type' => 'custom', 'recipient_name' => 'X', 'phone' => '8801711111111', 'body' => 'Hi', 'segments' => 1, 'status' => 'pending']);

        $box = new \stdClass();
        $box->r = fn () => Http::response('busy', 503);
        Http::fake(['sms.example.com/*' => fn () => ($box->r)()]);
        $m = $mk();
        app(Sender::class)->deliver($m->id);
        $m->refresh();
        $this->assertSame('pending', $m->status);
        $this->assertSame(1, $m->attempts);
        $this->assertTrue($m->next_attempt_at->isFuture());
        app(Sender::class)->deliver($m->id);                       // not yet time: nothing happens
        $this->assertSame(1, $m->fresh()->attempts);

        for ($i = 0; $i < 5; $i++) {
            Message::whereKey($m->id)->update(['next_attempt_at' => now()->subSecond()]);
            app(Sender::class)->deliver($m->id);
        }
        $this->assertSame('failed', $m->fresh()->status);
        $this->assertSame(Sender::MAX_ATTEMPTS, $m->fresh()->attempts);

        $box->r = fn () => Http::response(['code' => 400, 'error' => 'bad'], 200);
        $n = $mk();
        app(Sender::class)->deliver($n->id);
        $this->assertSame('failed', $n->fresh()->status);
        $this->assertSame(1, $n->fresh()->attempts);

        // a failed one can be tried again by hand
        $box->r = fn () => Http::response(['code' => 202, 'id' => 'M-9'], 200);
        $this->actingAs($this->admin)->post(route('sms.report.retry', $n->id))->assertSessionHas('success');
        app(Sender::class)->deliver($n->id);
        $this->assertSame('sent', $n->fresh()->status);
    }

    public function test_scheduled_messages_wait_until_their_time(): void
    {
        $g = $this->gateway();
        Http::fake(['sms.example.com/*' => Http::response(['code' => 202, 'id' => 'M-2'], 200)]);
        $at = now('Asia/Dhaka')->addHour()->format('Y-m-d\TH:i');

        $this->actingAs($this->admin)->post(route('sms.send.store'), ['audience' => 'custom', 'numbers' => '01711111111 01711111111 01900000000', 'body' => 'Later', 'gateway_id' => $g->id, 'when' => 'later', 'scheduled_at' => $at, 'token' => str_repeat('s', 40)])->assertSessionHasNoErrors();
        $this->assertSame(2, Message::where('status', 'scheduled')->count());

        app(Upkeep::class)->run();
        $this->assertSame(2, Message::where('status', 'scheduled')->count());
        Http::assertNothingSent();

        $this->travel(2)->hours();
        app(Upkeep::class)->run();
        $this->assertSame(0, Message::where('status', 'scheduled')->count());
    }

    public function test_automatic_messages_follow_the_records_once(): void
    {
        $g = $this->gateway();
        $class = $this->makeClass('Class 8', 'A');
        $old = $this->student($class, 'Before', '01711111111');

        $rule = Rule::where('key', 'admission')->first();
        $this->actingAs($this->admin)->put(route('sms.setup.rules.update', $rule->id), ['is_active' => true, 'template_id' => $rule->template_id, 'skip_bulk_over' => 20])->assertSessionHasNoErrors();

        // nothing for who was admitted before it was switched on
        $this->assertSame(0, app(Automation::class)->run()['admission']);

        $new = $this->student($class, 'After', '01822222222');
        $this->assertSame(1, app(Automation::class)->run()['admission']);
        $this->assertSame(0, app(Automation::class)->run()['admission']);
        $m = Message::first();
        $this->assertSame('auto', $m->source);
        $this->assertStringContainsString('After', $m->body);
        $this->assertSame('admission:' . $new->id, $m->dedupe_key);

        // a crowd at once is an import: nothing is sent
        foreach (range(1, 25) as $i) {
            $this->student($class, 'Bulk ' . $i, '0171000' . str_pad((string) $i, 4, '0', STR_PAD_LEFT));
        }
        $this->assertSame(0, app(Automation::class)->run()['admission']);
        $this->assertSame(1, Message::count());
    }

    public function test_permissions_and_pages(): void
    {
        $g = $this->gateway();
        Message::create(['gateway_id' => $g->id, 'recipient_type' => 'custom', 'recipient_name' => 'X', 'phone' => '8801711111111', 'body' => 'Hi', 'segments' => 1, 'status' => 'delivered', 'sent_at' => now()]);

        $none = $this->makeUser('sms_none');
        $this->actingAs($none)->get(route('sms.dashboard'))->assertForbidden();
        $this->get(route('sms.send.create'))->assertForbidden();
        $this->post(route('sms.send.preview'), ['audience' => 'custom', 'body' => 'x'])->assertForbidden();

        $this->actingAs($this->admin);
        foreach (['sms.dashboard', 'sms.setup.index', 'sms.templates.index', 'sms.send.create', 'sms.report.index'] as $r) {
            $this->get(route($r))->assertOk();
        }
        foreach (['rules', 'history'] as $tab) {
            $this->get(route('sms.setup.index', ['tab' => $tab]))->assertOk();
        }
        $this->get(route('sms.templates.index', ['tab' => 'categories']))->assertOk();
        $this->get(route('sms.report.index', ['tab' => 'summary']))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Sms/Report'));
        $this->get(route('sms.report.export'))->assertOk();
        $this->get(route('sms.report.show', Message::first()->id))->assertOk()->assertJsonPath('phone', '8801711111111');
    }
}
