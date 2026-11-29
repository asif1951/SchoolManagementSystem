<?php

namespace App\Services\Accounts;

use Illuminate\Support\Facades\DB;

/** The settings of the Accounts module (a key-value table), with their defaults. */
class Settings
{
    private const DEFAULTS = [
        // {PREFIX} the voucher type's prefix · {YEAR} the year the fiscal year starts in · {SEQ} or {SEQ:n} the number, padded to n digits
        'voucher_format' => '{PREFIX}-{YEAR}-{SEQ:4}',
        'voucher_prefixes' => [],
    ];

    public static function get(string $key): mixed
    {
        $stored = DB::table('account_settings')->where('key', $key)->value('value');

        return $stored === null ? (self::DEFAULTS[$key] ?? null) : json_decode($stored, true);
    }

    public static function put(string $key, mixed $value): void
    {
        DB::table('account_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'updated_at' => now()]);
    }
}
