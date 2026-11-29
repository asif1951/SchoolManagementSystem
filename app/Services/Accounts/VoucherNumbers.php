<?php

namespace App\Services\Accounts;

use App\Models\Accounts\FiscalYear;
use App\Models\Accounts\JournalEntry;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Voucher numbers: one series per voucher type per fiscal year. */
class VoucherNumbers
{
    /** Takes the next number. Call inside the posting transaction: a failed posting then leaves no gap. */
    public function next(FiscalYear $year, string $type, ?string $pattern = null, ?string $prefix = null): string
    {
        DB::transactionLevel() > 0 || throw new LogicException('A voucher number is taken inside a transaction.');
        $key = ['fiscal_year_id' => $year->id, 'voucher_type' => $type];
        DB::table('voucher_sequences')->insertOrIgnore($key + ['last' => 0]);
        $n = (int) DB::table('voucher_sequences')->where($key)->lockForUpdate()->value('last') + 1;
        DB::table('voucher_sequences')->where($key)->update(['last' => $n]);

        return $this->format($year, $type, $n, $pattern, $prefix);
    }

    public function format(FiscalYear $year, string $type, int $n, ?string $pattern = null, ?string $prefix = null): string
    {
        $pattern ??= (string) Settings::get('voucher_format');

        if (! preg_match('/\{SEQ(:\d{1,2})?\}/', $pattern)) {
            $pattern .= '-{SEQ:4}';                    // a format without a number could never be unique
        }

        $prefix ??= Settings::get('voucher_prefixes')[$type] ?? JournalEntry::TYPES[$type];
        $out = strtr($pattern, ['{PREFIX}' => $prefix, '{YEAR}' => $year->starts_on->format('Y')]);

        return preg_replace_callback('/\{SEQ(?::(\d{1,2}))?\}/', fn ($m) => str_pad((string) $n, (int) ($m[1] ?? 1), '0', STR_PAD_LEFT), $out);
    }
}
