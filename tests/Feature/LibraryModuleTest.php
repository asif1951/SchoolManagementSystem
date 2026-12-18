<?php

namespace Tests\Feature;

use App\Models\Library\Book;
use App\Models\Library\Distribution;
use App\Models\Library\Term;
use App\Models\Library\Trade;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\Library\Figures;
use App\Services\Library\Inventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesSchoolData;
use Tests\TestCase;

class LibraryModuleTest extends TestCase
{
    use RefreshDatabase, MakesSchoolData;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(User::ROLE_ADMIN);
    }

    private function book(array $a = []): Book
    {
        static $n = 0;

        return Book::create($a + ['code' => 'B' . ++$n, 'title' => 'Book ' . $n, 'purchase_price' => 50, 'sale_price' => 80, 'in_school' => true, 'in_business' => true]);
    }

    private function method(): Term
    {
        return Term::where('kind', 'method')->first();
    }

    public function test_receive_and_distribute_move_the_school_stock_and_never_go_negative(): void
    {
        $book = $this->book();
        $class = $this->makeClass('Class 6', 'A');
        $a = $this->makeStudent($class);
        $b = $this->makeStudent($class);

        $this->actingAs($this->admin)->post(route('lib.stock.receive', 'school'), ['book_id' => $book->id, 'qty' => 1, 'source' => 'donation', 'received_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(1, Inventory::qty($book->id, 'school'));

        $this->post(route('lib.dist.store'), ['class_id' => $class->id, 'book_id' => $book->id, 'student_ids' => [$a->id, $b->id], 'qty' => 1, 'given_on' => now()->toDateString()])->assertSessionHas('error');
        $this->assertSame(1, Inventory::qty($book->id, 'school'));
        $this->assertSame(0, Distribution::count());

        $this->post(route('lib.dist.store'), ['class_id' => $class->id, 'book_id' => $book->id, 'student_ids' => [$a->id], 'qty' => 1, 'given_on' => now()->toDateString()])->assertSessionHas('success');
        $this->assertSame(0, Inventory::qty($book->id, 'school'));

        $d = Distribution::first();
        $this->post(route('lib.dist.close', $d->id), ['action' => 'returned'])->assertSessionHas('success');
        $this->assertSame(1, Inventory::qty($book->id, 'school'));
        $this->post(route('lib.dist.close', $d->id), ['action' => 'lost'])->assertSessionHas('error');
    }

    public function test_purchase_sale_return_and_dues_keep_stock_and_money_in_step(): void
    {
        $book = $this->book();
        $m = $this->method()->id;
        $this->actingAs($this->admin);

        $supplier = \App\Models\Library\Party::create(['kind' => 'supplier', 'name' => 'S']);
        $customer = \App\Models\Library\Party::create(['kind' => 'customer', 'name' => 'C']);

        $this->post(route('lib.trades.store', 'purchase'), ['party_id' => $supplier->id, 'trade_date' => now()->toDateString(), 'items' => [['book_id' => $book->id, 'qty' => 10, 'price' => 50]], 'paid' => 500, 'method_id' => $m])->assertSessionHasNoErrors();
        $this->assertSame(10, Inventory::qty($book->id, 'business'));

        // selling more than is on the shelf is refused and changes nothing
        $this->post(route('lib.trades.store', 'sale'), ['trade_date' => now()->toDateString(), 'items' => [['book_id' => $book->id, 'qty' => 11, 'price' => 80]], 'paid' => 880, 'method_id' => $m])->assertSessionHas('error');
        $this->assertSame(10, Inventory::qty($book->id, 'business'));
        $this->assertSame(1, Trade::count());

        // a credit sale needs a customer
        $this->post(route('lib.trades.store', 'sale'), ['trade_date' => now()->toDateString(), 'items' => [['book_id' => $book->id, 'qty' => 2, 'price' => 80]], 'paid' => 0])->assertSessionHas('error');

        $this->post(route('lib.trades.store', 'sale'), ['party_id' => $customer->id, 'trade_date' => now()->toDateString(), 'items' => [['book_id' => $book->id, 'qty' => 4, 'price' => 80]], 'discount' => 20, 'paid' => 100, 'method_id' => $m])->assertSessionHasNoErrors();
        $sale = Trade::where('kind', 'sale')->first();
        $this->assertSame(6, Inventory::qty($book->id, 'business'));
        $this->assertEquals(300.0, $sale->total);
        $this->assertEquals(200.0, $sale->due);

        $this->post(route('lib.trades.pay', $sale->id), ['amount' => 250, 'method_id' => $m, 'paid_on' => now()->toDateString()])->assertSessionHas('error');
        $this->post(route('lib.trades.pay', $sale->id), ['amount' => 200, 'method_id' => $m, 'paid_on' => now()->toDateString()])->assertSessionHas('success');
        $this->assertEquals(0.0, $sale->fresh()->due);

        // one book back: 300/320 of 80 = 75; paid in full, so 75 can be given back
        $item = $sale->items()->first();
        $this->post(route('lib.trades.return', $sale->id), ['items' => [$item->id => 1], 'return_date' => now()->toDateString(), 'refund' => 75, 'method_id' => $m])->assertSessionHas('success');
        $this->assertSame(7, Inventory::qty($book->id, 'business'));
        $this->assertEquals(225.0, $sale->fresh()->paid);
        $this->assertEquals(0.0, $sale->fresh()->due);

        $p = Figures::profit();
        $this->assertEquals(225.0, $p['net_sales']);
        $this->assertEquals(150.0, $p['cost_of_sold']);
        $this->assertEquals(75.0, $p['gross']);

        $this->post(route('lib.money.store'), ['kind' => 'expense', 'term_id' => Term::where('kind', 'expense')->first()->id, 'amount' => 25, 'paid_on' => now()->toDateString(), 'method_id' => $m])->assertSessionHasNoErrors();
        $this->assertEquals(50.0, Figures::profit()['net']);
    }

    public function test_a_transfer_needs_approval_and_moves_both_stocks(): void
    {
        $book = $this->book();
        $this->actingAs($this->admin);
        $this->post(route('lib.stock.adjust', 'school'), ['book_id' => $book->id, 'mode' => 'add', 'qty' => 5])->assertSessionHas('success');

        $this->post(route('lib.transfers.store'), ['book_id' => $book->id, 'from_scope' => 'school', 'qty' => 3])->assertSessionHas('success');
        $this->assertSame(5, Inventory::qty($book->id, 'school'));

        $t = \App\Models\Library\Transfer::first();
        $this->post(route('lib.transfers.decide', [$t->id, 'approve']))->assertSessionHas('success');
        $this->assertSame(2, Inventory::qty($book->id, 'school'));
        $this->assertSame(3, Inventory::qty($book->id, 'business'));
        $this->post(route('lib.transfers.decide', [$t->id, 'approve']))->assertSessionHas('error');
    }

    public function test_permissions_and_every_page_renders(): void
    {
        $this->book();
        $none = $this->makeUser('library_none');
        $this->actingAs($none)->get(route('lib.dashboard', 'school'))->assertForbidden();

        $this->actingAs($this->admin);
        foreach ([['lib.dashboard', 'school'], ['lib.dashboard', 'business'], ['lib.books', 'school'], ['lib.books', 'business'], ['lib.stock', 'school'], ['lib.stock', 'business']] as [$r, $s]) {
            $this->get(route($r, $s))->assertOk();
        }
        $this->get(route('lib.stock', ['scope' => 'school', 'tab' => 'ledger']))->assertOk();
        $this->get(route('lib.stock', ['scope' => 'school', 'tab' => 'receives']))->assertOk();
        foreach (['lib.dist', 'lib.dues', 'lib.money', 'lib.transfers', 'lib.terms'] as $r) {
            $this->get(route($r))->assertOk();
        }
        $this->get(route('lib.parties', 'customer'))->assertOk();
        $this->get(route('lib.parties', 'supplier'))->assertOk();
        foreach (['purchase', 'sale'] as $k) {
            $this->get(route('lib.trades', $k))->assertOk();
            $this->get(route('lib.trades', ['kind' => $k, 'tab' => 'returns']))->assertOk();
            $this->get(route('lib.trades.create', $k))->assertOk();
        }
        foreach (['school', 'business'] as $scope) {
            foreach (array_keys(\App\Services\Library\Reports::LIST[$scope]) as $report) {
                $this->get(route('lib.reports', [$scope, $report]))->assertOk()->assertInertia(fn (Assert $p) => $p->component('Library/Reports'));
                $this->get(route('lib.reports.export', [$scope, $report]))->assertOk();
            }
        }
    }

    private function makeStudent($class): Student
    {
        static $n = 0;
        $n++;

        return Student::create(['student_name' => 'Stu ' . $n, 'student_id' => 'LB' . $n . '0000', 'academic_year' => (int) $class->academic_year, 'class_id' => $class->id, 'admission_date' => now()->toDateString(), 'status' => 'active']);
    }

    public function test_the_public_library_page_lists_only_public_active_books_without_prices(): void
    {
        $this->book(['title' => 'Shown Book', 'is_public' => true]);
        $this->book(['title' => 'Hidden Book']);
        $this->book(['title' => 'Off Book', 'is_public' => true, 'is_active' => false]);

        $this->get('/library')->assertOk()->assertInertia(fn (Assert $p) => $p->component('PublicLibrary')
            ->has('rows.data', 1)->where('rows.data.0.title', 'Shown Book')->missing('rows.data.0.sale_price')->missing('rows.data.0.purchase_price'));

        $this->get('/library?search=nothing-like-it')->assertOk()->assertInertia(fn (Assert $p) => $p->has('rows.data', 0));
    }

    public function test_the_admin_can_switch_a_book_on_and_off_the_website(): void
    {
        $book = $this->book(['title' => 'Toggle Me']);

        $this->actingAs($this->admin)->post(route('lib.books.public', ['scope' => 'school', 'book' => $book->id]))->assertSessionHasNoErrors();
        $this->assertTrue($book->fresh()->is_public);
        $this->get('/library')->assertInertia(fn (Assert $p) => $p->has('rows.data', 1));

        $this->actingAs($this->admin)->post(route('lib.books.public', ['scope' => 'school', 'book' => $book->id]));
        $this->assertFalse($book->fresh()->is_public);
    }
}
