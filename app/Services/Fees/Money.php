<?php

namespace App\Services\Fees;

use App\Services\Accounts\Balances;
use Illuminate\Validation\ValidationException;

/** Amounts are worked in whole paisa, so nothing is lost to rounding. */
class Money
{
    /** from the database or a validated input */
    public static function paisa(mixed $value): int
    {
        return (int) round(((float) $value) * 100);
    }

    public static function taka(int $paisa): string
    {
        return Balances::taka($paisa);
    }

    /** to the nearest 1, 5 or 10 taka; 0 leaves the amount as it is */
    public static function round(int $paisa, int $nearest): int
    {
        return $nearest > 0 ? (int) round($paisa / ($nearest * 100)) * $nearest * 100 : $paisa;
    }

    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
