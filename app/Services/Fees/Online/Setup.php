<?php

namespace App\Services\Fees\Online;

use App\Models\Accounts\CashAccount;
use App\Models\Accounts\PaymentMethod;
use App\Models\User;
use App\Services\Accounts\Chart;
use App\Services\Accounts\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The settings of online payment: off, test or live, and the gateway's store for each. Passwords are stored encrypted and
 * never sent to a page. The first save also makes what a receipt needs: a payment method, the account its money waits in
 * until the gateway pays the bank, and the account name the receipts are collected under.
 */
class Setup
{
    public const KEY = 'online_payment';

    private const DEFAULTS = ['mode' => 'off', 'test_id' => '', 'test_password' => '', 'live_id' => '', 'live_password' => '', 'method_id' => null, 'user_id' => null];

    public static function all(): array
    {
        return array_replace(self::DEFAULTS, Settings::get(self::KEY) ?? []);
    }

    /** what a screen may see */
    public static function safe(): array
    {
        $s = self::all();

        return ['mode' => $s['mode'], 'test_id' => $s['test_id'], 'live_id' => $s['live_id'], 'has_test_password' => $s['test_password'] !== '', 'has_live_password' => $s['live_password'] !== ''];
    }

    /** the store of the test or the live gateway: [id, password], or null when it is not filled in */
    public static function store(bool $sandbox): ?array
    {
        $s = self::all();
        $kind = $sandbox ? 'test' : 'live';

        try {
            $password = $s["{$kind}_password"] === '' ? '' : Crypt::decryptString($s["{$kind}_password"]);
        } catch (DecryptException) {
            $password = '';                       // the application key was changed: the password has to be typed again
        }

        return $s["{$kind}_id"] !== '' && $password !== '' ? [$s["{$kind}_id"], $password] : null;
    }

    /** 'live' for everyone; 'test' only for the staff who set it up, since a test payment costs nothing */
    public static function modeFor(?User $user): string
    {
        $mode = self::all()['mode'];

        return match (true) {
            $mode === 'live' && self::store(false) !== null => 'live',
            $mode === 'test' && self::store(true) !== null && (bool) $user?->canDo('fees.manage_structures') => 'test',
            default => 'off',
        };
    }

    public static function methodId(): int
    {
        return (int) self::all()['method_id'];
    }

    /** the name online receipts are collected under; nobody can sign in with it */
    public static function collector(): User
    {
        return User::findOrFail(self::all()['user_id']);
    }

    public static function save(array $d, User $by): void
    {
        DB::transaction(function () use ($d, $by) {
            $s = self::all();
            $s['mode'] = $d['mode'];

            foreach (['test', 'live'] as $kind) {
                $s["{$kind}_id"] = trim((string) ($d["{$kind}_id"] ?? ''));
                filled($d["{$kind}_password"] ?? null) && $s["{$kind}_password"] = Crypt::encryptString(trim($d["{$kind}_password"]));
            }

            PaymentMethod::whereKey($s['method_id'])->exists() || $s['method_id'] = self::makeMethod($by);
            User::whereKey($s['user_id'])->exists() || $s['user_id'] = self::makeCollector();
            Settings::put(self::KEY, $s);
        });
    }

    private static function makeMethod(User $by): int
    {
        $cash = CashAccount::firstWhere('name', 'SSLCommerz') ?? CashAccount::create(['type' => 'bank', 'name' => 'SSLCommerz', 'bank_name' => 'SSLCommerz', 'branch' => 'Online',
            'account_name' => 'Online payments', 'account_number' => 'ONLINE', 'is_active' => true, 'account_id' => app(Chart::class)->under('bank_group', 'SSLCommerz', $by)->id]);

        return PaymentMethod::firstOrCreate(['name' => 'Online Payment'], ['name_bn' => 'অনলাইন পেমেন্ট', 'kind' => 'card', 'cash_account_id' => $cash->id, 'reference' => 'transaction_id',
            'is_active' => true, 'sort_order' => (int) PaymentMethod::max('sort_order') + 1])->id;
    }

    private static function makeCollector(): int
    {
        return User::create(['name' => 'Online Payment', 'email' => 'online-payment-' . Str::lower(Str::random(12)) . '@system.invalid', 'password' => Str::random(40),
            'role' => User::ROLE_USER, 'status' => User::STATUS_INACTIVE])->id;
    }
}
