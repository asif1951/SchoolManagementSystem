<?php

namespace App\Services\Library;

use App\Models\Library\Book;
use App\Models\Library\Payment;
use App\Models\Library\Trade;
use App\Models\Library\TradeItem;
use Illuminate\Support\Facades\DB;

/** Purchases, sales, their returns and the money paid on them. Stock and money always move together. */
final class Trader
{
    private const PAY = ['sale' => ['sale', 'in'], 'purchase' => ['purchase', 'out']];

    /** $d: kind, party_id, trade_date, discount, paid, method_id, note, items[{book_id, qty, price}] */
    public function create(array $d): Trade
    {
        return DB::transaction(function () use ($d) {
            $kind = $d['kind'];
            $lines = collect($d['items'])->groupBy(fn ($i) => $i['book_id'] . '|' . $i['price'])->map(fn ($g) => ['book_id' => (int) $g[0]['book_id'], 'price' => round((float) $g[0]['price'], 2), 'qty' => $g->sum('qty')])->values();
            $books = Book::whereIn('id', $lines->pluck('book_id'))->get()->keyBy('id');

            $subtotal = round($lines->sum(fn ($l) => $l['qty'] * $l['price']), 2);
            $discount = round((float) ($d['discount'] ?? 0), 2);
            $paid = round((float) ($d['paid'] ?? 0), 2);

            if ($discount > $subtotal) {
                throw new LibraryException('The discount cannot be more than the total.');
            }
            $total = round($subtotal - $discount, 2);
            if ($paid > $total) {
                throw new LibraryException('The amount paid cannot be more than the total.');
            }
            if ($paid > 0 && empty($d['method_id'])) {
                throw new LibraryException('Choose how the payment was made.');
            }
            if ($paid < $total && $kind === 'sale' && empty($d['party_id'])) {
                throw new LibraryException('A sale on credit needs a customer. Choose one or take the full payment.');
            }

            $trade = Trade::create([
                'kind' => $kind, 'party_id' => $d['party_id'] ?? null, 'trade_date' => $d['trade_date'], 'subtotal' => $subtotal,
                'discount' => $discount, 'total' => $total, 'paid' => 0, 'note' => $d['note'] ?? null, 'user_id' => auth()->id(),
            ]);
            Inventory::number($trade, $kind === 'sale' ? 'SAL' : 'PUR');

            foreach ($lines as $l) {
                $book = $books[$l['book_id']];
                TradeItem::create([
                    'trade_id' => $trade->id, 'book_id' => $book->id, 'qty' => $l['qty'], 'price' => $l['price'],
                    'cost' => $kind === 'sale' ? $book->purchase_price : $l['price'], 'amount' => round($l['qty'] * $l['price'], 2),
                ]);
                Inventory::move($book->id, 'business', $kind, $kind === 'sale' ? -$l['qty'] : $l['qty'], $trade->no);

                if ($kind === 'purchase') {
                    $book->update(['purchase_price' => $l['price'], 'in_business' => true]);
                }
            }

            if ($paid > 0) {
                $this->pay($trade, $paid, (int) $d['method_id'], $d['trade_date'], null);
            }

            return $trade->refresh();
        });
    }

    /** money received for a sale, or paid for a purchase */
    public function pay(Trade $trade, float $amount, int $methodId, string $date, ?string $note): Payment
    {
        return DB::transaction(function () use ($trade, $amount, $methodId, $date, $note) {
            $trade = Trade::whereKey($trade->id)->lockForUpdate()->first();
            $amount = round($amount, 2);

            if ($amount <= 0 || $amount > $trade->due) {
                throw new LibraryException($trade->due <= 0 ? "{$trade->no} has nothing left to pay." : "The amount must be between 0.01 and the due amount ({$trade->due}).");
            }

            [$kind, $dir] = self::PAY[$trade->kind];
            $payment = Payment::create(['kind' => $kind, 'direction' => $dir, 'amount' => $amount, 'paid_on' => $date, 'method_id' => $methodId, 'party_id' => $trade->party_id, 'trade_id' => $trade->id, 'note' => $note ?: $trade->no, 'user_id' => auth()->id()]);
            Inventory::number($payment, 'PAY');
            $trade->increment('paid', $amount);

            return $payment;
        });
    }

    /** $items: [item_id => qty]. Gives back stock and value; any money to give back is paid now. */
    public function giveBack(Trade $trade, array $items, string $date, float $refund, ?int $methodId, ?string $note)
    {
        return DB::transaction(function () use ($trade, $items, $date, $refund, $methodId, $note) {
            $trade = Trade::whereKey($trade->id)->lockForUpdate()->first();
            $ratio = $trade->subtotal > 0 ? $trade->total / $trade->subtotal : 1;
            $rows = TradeItem::where('trade_id', $trade->id)->whereIn('id', array_keys($items))->lockForUpdate()->get()->keyBy('id');
            $total = 0;

            $return = \App\Models\Library\LibReturn::create(['trade_id' => $trade->id, 'kind' => $trade->kind, 'return_date' => $date, 'total' => 0, 'refunded' => 0, 'note' => $note, 'user_id' => auth()->id()]);
            Inventory::number($return, $trade->kind === 'sale' ? 'SRT' : 'PRT');

            foreach ($items as $id => $qty) {
                $qty = (int) $qty;
                if ($qty <= 0) {
                    continue;
                }
                $item = $rows[$id] ?? throw new LibraryException('A line does not belong to this invoice.');
                if ($qty > $item->qty - $item->returned_qty) {
                    throw new LibraryException('Cannot return more than was ' . ($trade->kind === 'sale' ? 'sold' : 'bought') . ' and not yet returned.');
                }
                $amount = round($item->price * $qty * $ratio, 2);
                $total += $amount;
                $item->increment('returned_qty', $qty);
                \App\Models\Library\ReturnItem::create(['return_id' => $return->id, 'item_id' => $item->id, 'qty' => $qty, 'amount' => $amount]);
                Inventory::move($item->book_id, 'business', $trade->kind . '_return', $trade->kind === 'sale' ? $qty : -$qty, $return->no);
            }

            if ($total <= 0) {
                throw new LibraryException('Choose at least one book to return.');
            }

            $trade->increment('returned', $total);
            $trade->refresh();

            // what was paid beyond what is now owed can be given back
            $over = round(max(0, $trade->paid - ($trade->total - $trade->returned)), 2);
            $refund = round($refund, 2);
            if ($refund > $over) {
                throw new LibraryException("At most {$over} can be given back now.");
            }
            if ($refund > 0) {
                if (! $methodId) {
                    throw new LibraryException('Choose how the money was given back.');
                }
                $isSale = $trade->kind === 'sale';
                $p = Payment::create(['kind' => $isSale ? 'refund_out' : 'refund_in', 'direction' => $isSale ? 'out' : 'in', 'amount' => $refund, 'paid_on' => $date, 'method_id' => $methodId, 'party_id' => $trade->party_id, 'trade_id' => $trade->id, 'note' => $return->no, 'user_id' => auth()->id()]);
                Inventory::number($p, 'PAY');
                $trade->decrement('paid', $refund);
            }
            $return->update(['total' => $total, 'refunded' => $refund]);

            return $return;
        });
    }
}
