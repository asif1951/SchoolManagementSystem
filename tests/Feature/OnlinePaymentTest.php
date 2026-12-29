<?php

namespace Tests\Feature;

use App\Models\Fees\Head;
use App\Models\Fees\OnlinePayment;
use App\Models\Fees\Receipt;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\Fees\Online\Payments;
use App\Services\Fees\Online\Setup;
use App\Services\Accounts\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;
    private SchoolClass $class;
    private Student $rahim;

    /** tran_id => what the gateway answers for it (status, amount…); 'down' stops every answer */
    private array $bank = [];

    private bool $down = false;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-08-20 10:00:00');
        Queue::fake();                                        // receipts are made when a test says so
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
        $this->openBooks();
        $this->class = $this->makeClass('Class 8', 'A', 2026);
        $this->rahim = $this->makeStudent($this->class, 'Rahim Uddin', ['date_of_birth' => '2012-03-04']);
        $this->gateway();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function gateway(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Sent $r) {
            if ($this->down) {
                return Http::response('', 500);
            }
            if (str_contains($r->url(), 'gwprocess')) {
                return Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://securepay.sslcommerz.com/pay/' . $r['tran_id']]);
            }
            if ($r['store_passwd'] === 'wrong') {
                return Http::response(['APIConnect' => 'FAILED', 'element' => []]);
            }
            if (str_contains($r->url(), 'merchantTransID')) {
                $e = $this->bank[$r['tran_id']] ?? null;

                return Http::response(['APIConnect' => 'DONE', 'no_of_trans_found' => $e ? 1 : 0, 'element' => [$e ? $e + ['tran_id' => $r['tran_id'], 'val_id' => 'V' . $r['tran_id']] : ['tran_id' => $r['tran_id'], 'status' => 'INVALID']]]);
            }
            $id = substr($r['val_id'], 1);

            return Http::response(($this->bank[$id] ?? ['status' => 'INVALID_TRANSACTION']) + ['APIConnect' => 'DONE', 'tran_id' => $id, 'currency_type' => 'BDT', 'bank_tran_id' => "B{$id}", 'card_type' => 'BKASH-BKash', 'risk_level' => '0']);
        });
    }

    private function setMode(string $mode, array $over = [])
    {
        return $this->actingAs($this->admin)->put(route('fee.online.setup'), $over + ['mode' => $mode, 'test_id' => 'testbox', 'test_password' => 'qwerty', 'live_id' => 'school', 'live_password' => 'secret-pass']);
    }

    private function live(): void
    {
        $this->setMode('live')->assertSessionHasNoErrors()->assertSessionHas('success');
        auth()->logout();
    }

    private function due(Student $s, int $amount = 1000, string $month = '2026-08'): int
    {
        $head = Head::where('name_en', 'Tuition Fee')->firstOrFail();

        return DB::table('fee_dues')->insertGetId(['student_id' => $s->id, 'profile_id' => $s->profile_id ?: $s->id, 'fee_head_id' => $head->id, 'class_id' => $s->class_id, 'academic_year' => '2026',
            'period_key' => "m:{$month}", 'period_label' => Carbon::parse("{$month}-01")->format('F Y'), 'period_start' => "{$month}-01", 'due_date' => "{$month}-10", 'amount' => $amount, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function who(?Student $s = null): array
    {
        return ['student_id' => ($s ?? $this->rahim)->student_id, 'date_of_birth' => '2012-03-04'];
    }

    private function begin(array $dues, $amount = null, ?Student $s = null): OnlinePayment
    {
        $this->postJson(route('pay-fees.pay'), $this->who($s) + ['dues' => $dues, 'amount' => $amount])->assertOk()->assertJsonStructure(['url']);

        return OnlinePayment::latest('id')->firstOrFail();
    }

    private function pays(OnlinePayment $p, array $over = []): void
    {
        $this->bank[$p->tran_id] = $over + ['status' => 'VALID', 'amount' => $p->amount, 'store_amount' => number_format($p->amount * 0.98, 2, '.', '')];
    }

    private function settle(): void
    {
        $payments = app(Payments::class);
        $payments->settle($payments->waiting(100));
    }

    public function test_it_is_closed_until_the_store_is_entered_and_then_open(): void
    {
        $this->get('/pay-fees')->assertOk()->assertInertia(fn (Page $p) => $p->component('PublicPayFees')->where('mode', 'off'));
        $this->postJson(route('pay-fees.dues'), $this->who())->assertForbidden();
        $this->actingAs($this->makeUser(User::ROLE_CASHIER))->put(route('fee.online.setup'), ['mode' => 'live'])->assertForbidden();

        $this->setMode('live', ['live_password' => ''])->assertSessionHasErrors('live_password');
        $this->setMode('live', ['live_password' => 'wrong'])->assertSessionHasErrors('live_password');
        $this->assertSame('off', Setup::all()['mode']);

        $this->live();
        $this->assertStringNotContainsString('secret-pass', (string) DB::table('account_settings')->where('key', Setup::KEY)->value('value'));
        $this->get('/pay-fees')->assertInertia(fn (Page $p) => $p->where('mode', 'live'));
        // a blank password keeps the saved one, and no password is ever sent to a page
        $this->setMode('live', ['live_password' => '', 'test_password' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['school', 'secret-pass'], Setup::store(false));
        $this->actingAs($this->admin)->get(route('fee.online'))->assertOk()->assertDontSee('secret-pass')->assertInertia(fn (Page $p) => $p->component('Fees/Online')->where('setup.has_live_password', true));
        // the online method is not offered at the counter
        $this->get(route('fee.collect'))->assertInertia(fn (Page $p) => $p->where('methods', fn ($m) => collect($m)->where('id', Setup::methodId())->isEmpty()));
    }

    public function test_dues_are_shown_only_for_the_right_id_and_birth_date(): void
    {
        $this->live();
        $this->due($this->rahim);
        $this->postJson(route('pay-fees.dues'), $this->who())->assertOk()->assertJsonPath('student.name', 'Rahim Uddin')->assertJsonPath('dues.0.total', 1000);
        $this->postJson(route('pay-fees.dues'), ['date_of_birth' => '2012-03-05'] + $this->who())->assertNotFound();
        $this->postJson(route('pay-fees.pay'), ['date_of_birth' => '2012-03-05', 'dues' => [1]] + $this->who())->assertNotFound();
    }

    public function test_a_payment_becomes_one_receipt_in_the_books(): void
    {
        $this->live();
        $due = $this->due($this->rahim);
        $p = $this->begin([$due]);
        $this->pays($p);

        // the visitor comes back and the gateway sends its notice, several times over
        $back = $this->post(route('pay-fees.return', [$p->token, 'success']), ['status' => 'VALID'])->assertRedirect(route('pay-fees.status', $p->token));
        $this->assertEmpty($back->headers->getCookies(), 'the return from the gateway must not replace the visitor\'s session');
        $this->post(route('pay-fees.return', [$p->token, 'ipn']), ['status' => 'VALID'])->assertOk();
        $this->assertSame('checking', $p->refresh()->status);

        // the waiting page makes the receipt at once when nobody else is in line
        $this->getJson(route('pay-fees.check', $p->token))->assertOk()->assertJson(['status' => 'paid']);
        $this->post(route('pay-fees.return', [$p->token, 'ipn']), ['status' => 'VALID'])->assertOk();
        $this->settle();

        $r = Receipt::sole();
        $this->assertSame(['1000.00', $p->refresh()->fee_receipt_id, '20.00'], [$r->total, $r->id, $p->charge]);
        $this->assertSame('Online Payment', $r->collector->name);
        $this->assertSame('0.00', DB::table('fee_dues')->value('balance'));
        $this->assertDatabaseHas('fee_receipt_payments', ['fee_receipt_id' => $r->id, 'payment_method_id' => Setup::methodId(), 'reference' => "B{$p->tran_id}", 'amount' => 1000]);
        $this->assertSame('posted', $r->journalEntry->status);
        $this->get(route('pay-fees.status', $p->token))->assertInertia(fn (Page $page) => $page->component('PublicPayStatus')->where('values.status', 'paid')->where('values.receipt.data.number', $r->receipt_no));
        $this->actingAs($this->admin)->get(route('fee.online', ['search' => 'Rahim', 'from' => '2026-08-20', 'to' => '2026-08-20']))
            ->assertInertia(fn (Page $page) => $page->where('rows.data.0.receipt.id', $r->id)->where('sum.n', 1));
    }

    public function test_nothing_said_by_the_browser_is_believed(): void
    {
        $this->live();
        $p = $this->begin([$this->due($this->rahim)]);

        // "success" with no money at the gateway
        $this->post(route('pay-fees.return', [$p->token, 'success']), ['status' => 'VALID', 'val_id' => 'made-up', 'amount' => '1000.00']);
        $this->settle();
        $this->assertSame('checking', $p->refresh()->status);
        $this->assertSame(0, Receipt::count());
        // it stops asking in the end
        for ($i = 0; $i < 10; $i++) {
            Carbon::setTestNow(now()->addDays(2));
            $this->settle();
        }
        $this->assertSame(['failed', null], [$p->refresh()->status, $p->next_check_at]);

        // less money than asked for, or another currency, makes no receipt
        Carbon::setTestNow('2026-08-20 11:00:00');
        $p = $this->begin([$p->dues[0]]);
        $this->pays($p, ['amount' => '10.00']);
        $this->post(route('pay-fees.return', [$p->token, 'success']));
        $this->settle();
        $this->assertSame('attention', $p->refresh()->status);
        $this->assertSame(0, Receipt::count());
    }

    public function test_a_payment_nobody_came_back_from_is_found(): void
    {
        $this->live();
        $p = $this->begin([$this->due($this->rahim)]);
        $this->pays($p);
        $this->settle();
        $this->assertSame('started', $p->refresh()->status);          // too early to ask

        Carbon::setTestNow(now()->addMinutes(16));
        $this->down = true;
        $this->settle();
        $this->assertSame('started', $p->refresh()->status);          // the gateway is down: asked again
        $this->down = false;
        Carbon::setTestNow(now()->addMinutes(3));
        $this->settle();
        $this->assertSame('paid', $p->refresh()->status);
        $this->assertSame(1, Receipt::count());
    }

    public function test_a_cancelled_payment_can_be_made_again(): void
    {
        $this->live();
        $due = $this->due($this->rahim);
        $p = $this->begin([$due]);
        $same = $this->begin([$due]);
        $this->assertSame($p->id, $same->id);                          // the same page of the gateway, not a second one
        $this->post(route('pay-fees.return', [$p->token, 'cancel']))->assertRedirect();
        $this->assertSame('cancelled', $p->refresh()->status);
        $this->assertNotSame($p->id, $this->begin([$due])->id);
    }

    public function test_part_payment_follows_the_fee_rules(): void
    {
        $this->live();
        $due = $this->due($this->rahim);
        $p = $this->begin([$due], '400.50');
        $this->pays($p);
        $this->post(route('pay-fees.return', [$p->token, 'success']));
        $this->settle();
        $this->assertSame('599.50', DB::table('fee_dues')->value('balance'));
    }

    public function test_a_part_is_refused_where_the_rules_refuse_it(): void
    {
        Settings::put('fee_rules', ['partial' => ['allow' => false]]);
        $this->live();
        $due = $this->due($this->rahim);
        $this->postJson(route('pay-fees.pay'), $this->who() + ['dues' => [$due], 'amount' => 100])->assertStatus(422);
        $this->postJson(route('pay-fees.pay'), $this->who() + ['dues' => [$due], 'amount' => 700])->assertStatus(422);
        $this->postJson(route('pay-fees.pay'), $this->who() + ['dues' => [999999]])->assertStatus(422);
    }

    public function test_the_late_fee_is_that_of_the_day_it_was_begun(): void
    {
        Settings::put('fee_rules', ['late' => ['enabled' => true, 'type' => 'per_day', 'value' => 10]]);
        $this->live();
        $p = $this->begin([$this->due($this->rahim)]);
        $this->assertSame('1100.00', $p->amount);
        $this->pays($p);
        Carbon::setTestNow(now()->addDays(1));
        $this->settle();
        $this->assertSame('paid', $p->refresh()->status);
        $this->assertSame('100.00', Receipt::sole()->late_paid);
    }

    public function test_money_for_a_fee_already_paid_waits_for_the_office(): void
    {
        $this->live();
        $first = $this->due($this->rahim);
        $p = $this->begin([$first]);
        // meanwhile the cashier took the same fee
        DB::table('fee_dues')->where('id', $first)->update(['paid' => 1000]);
        $this->pays($p);
        $this->post(route('pay-fees.return', [$p->token, 'success']));
        $this->settle();
        $this->assertSame('attention', $p->refresh()->status);
        $this->assertSame(0, Receipt::count());

        $this->due($this->rahim, 700, '2026-09');
        DB::table('fee_overrides')->insert(['student_id' => $this->rahim->id, 'fee_head_id' => Head::where('name_en', 'Tuition Fee')->value('id'), 'amount' => 700]);
        $this->actingAs($this->makeUser(User::ROLE_CASHIER))->post(route('fee.online.resolve', $p), ['how' => 'place'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('fee.online.resolve', $p), ['how' => 'retry'])->assertSessionHasErrors('online');
        $this->actingAs($this->admin)->post(route('fee.online.resolve', $p), ['how' => 'refund'])->assertSessionHasErrors('note');
        $this->actingAs($this->admin)->post(route('fee.online.resolve', $p), ['how' => 'place'])->assertSessionHasNoErrors();
        $this->assertSame(['700.00', '300.00'], [Receipt::sole()->fee_paid, Receipt::sole()->advance_in]);
        $this->assertSame('paid', $p->refresh()->status);
        $this->actingAs($this->admin)->post(route('fee.online.resolve', $p), ['how' => 'place'])->assertSessionHasErrors('online');
        $this->assertSame(1, Receipt::count());
    }

    public function test_a_test_payment_is_for_staff_only_and_touches_no_fee(): void
    {
        $due = $this->due($this->rahim);
        $this->setMode('test')->assertSessionHasNoErrors();
        $p = $this->begin([$due]);
        $this->pays($p);
        $this->post(route('pay-fees.return', [$p->token, 'success']));
        $this->settle();
        $this->assertSame(['paid', null], [$p->refresh()->status, $p->fee_receipt_id]);
        $this->assertSame('1000.00', DB::table('fee_dues')->value('balance'));

        auth()->logout();
        $this->get('/pay-fees')->assertInertia(fn (Page $page) => $page->where('mode', 'off'));
        $this->postJson(route('pay-fees.pay'), $this->who() + ['dues' => [$due]])->assertForbidden();
    }

    public function test_many_at_once_each_get_their_own_receipt(): void
    {
        $this->live();
        $payments = [];
        for ($i = 0; $i < 30; $i++) {
            $s = $this->makeStudent($this->class, "Student {$i}", ['date_of_birth' => '2012-03-04']);
            $payments[] = $p = $this->begin([$this->due($s, 500 + $i)], null, $s);
            $this->pays($p);
            $this->post(route('pay-fees.return', [$p->token, 'ipn']), ['status' => 'VALID'])->assertOk();
        }
        (new \App\Jobs\SettleOnlinePayments())->handle(app(Payments::class));
        $this->assertSame(30, Receipt::distinct()->count('receipt_no'));
        $this->assertSame(30, OnlinePayment::where('status', 'paid')->count());
        $this->assertSame(0, DB::table('fee_dues')->where('balance', '>', 0)->count());
    }
}
