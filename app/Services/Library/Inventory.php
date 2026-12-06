<?php

namespace App\Services\Library;

use App\Models\Library\Book;
use App\Models\Library\Movement;
use App\Models\Library\Stock;

/** The only place stock changes: every change is written to the ledger and can never take a count below zero. */
final class Inventory
{
    public const SCOPES = ['school' => 'School Book Library', 'business' => 'School Business Library'];

    /** Call inside a transaction. Returns the new quantity. */
    public static function move(int $bookId, string $scope, string $kind, int $change, ?string $ref = null, ?string $note = null): int
    {
        $row = Stock::where(['book_id' => $bookId, 'scope' => $scope])->lockForUpdate()->first()
            ?? Stock::firstOrCreate(['book_id' => $bookId, 'scope' => $scope], ['qty' => 0]);

        $new = $row->qty + $change;

        if ($new < 0) {
            $title = Book::whereKey($bookId)->value('title');
            throw new LibraryException("Not enough stock of \"{$title}\": only {$row->qty} in the " . strtolower(self::SCOPES[$scope]) . '.');
        }

        $row->update(['qty' => $new]);

        Movement::create([
            'book_id' => $bookId, 'scope' => $scope, 'kind' => $kind, 'change' => $change, 'balance' => $new,
            'ref' => $ref, 'note' => $note, 'user_id' => auth()->id(), 'created_at' => now(),
        ]);

        return $new;
    }

    public static function qty(int $bookId, string $scope): int
    {
        return (int) Stock::where(['book_id' => $bookId, 'scope' => $scope])->value('qty');
    }

    /** gives a saved record its number: PREFIX-2026-00012 */
    public static function number($model, string $prefix): void
    {
        $model->forceFill(['no' => sprintf('%s-%s-%05d', $prefix, now()->format('Y'), $model->getKey())])->saveQuietly();
    }
}
