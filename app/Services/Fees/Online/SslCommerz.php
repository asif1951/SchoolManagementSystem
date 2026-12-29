<?php

namespace App\Services\Fees\Online;

use App\Models\Fees\OnlinePayment;
use App\Services\Fees\Money;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * SSLCommerz, API v4. What a browser or a notification claims is never believed: whether money arrived is only ever read
 * from the gateway itself, asked by our own transaction number.
 */
class SslCommerz
{
    /** asked at the same time */
    private const TOGETHER = 20;

    private static function host(bool $sandbox): string
    {
        return $sandbox ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';
    }

    /**
     * Open a payment page.
     *
     * @return array{url:?string, error:?string}
     */
    public function start(OnlinePayment $p, array $customer): array
    {
        $store = Setup::store($p->sandbox);
        $back = fn (string $result) => route('pay-fees.return', [$p->token, $result]);

        try {
            $r = Http::asForm()->connectTimeout(8)->timeout(20)->post(self::host($p->sandbox) . '/gwprocess/v4/api.php', [
                'store_id' => $store[0] ?? '', 'store_passwd' => $store[1] ?? '', 'total_amount' => $p->amount, 'currency' => 'BDT', 'tran_id' => $p->tran_id,
                'success_url' => $back('success'), 'fail_url' => $back('fail'), 'cancel_url' => $back('cancel'), 'ipn_url' => $back('ipn'),
                'cus_name' => Str::limit($customer['name'], 47), 'cus_email' => $customer['email'], 'cus_phone' => $customer['phone'], 'cus_add1' => 'Bangladesh', 'cus_city' => 'Dhaka',
                'cus_postcode' => '1000', 'cus_country' => 'Bangladesh', 'shipping_method' => 'NO', 'num_of_item' => 1, 'product_name' => 'School fees', 'product_category' => 'Education',
                'product_profile' => 'non-physical-goods', 'emi_option' => 0,
            ])->json();
        } catch (\Throwable $e) {
            report($e);

            return ['url' => null, 'error' => 'The payment gateway did not answer.'];
        }

        $url = (string) ($r['GatewayPageURL'] ?? '');

        // only an address of the gateway is ever followed
        return ($r['status'] ?? '') === 'SUCCESS' && preg_match('~^https://([a-z0-9-]+\.)*sslcommerz\.com/~i', $url)
            ? ['url' => $url, 'error' => null] : ['url' => null, 'error' => Str::limit((string) ($r['failedreason'] ?? '') ?: 'The payment gateway refused the request.', 200)];
    }

    /** 'ok' the store is accepted · 'refused' wrong ID or password · 'silent' no answer */
    public function ping(bool $sandbox): string
    {
        try {
            $r = $this->ask(Http::createPendingRequest(), $sandbox, 'merchantTransIDvalidationAPI.php', ['tran_id' => 'PING' . Str::upper(Str::random(12))]);

            return match ($r->json('APIConnect')) {
                'DONE' => 'ok', null => 'silent', default => 'refused',
            };
        } catch (\Throwable) {
            return 'silent';
        }
    }

    private function ask($http, bool $sandbox, string $api, array $query)
    {
        [$id, $password] = Setup::store($sandbox) ?? ['', ''];

        return $http->connectTimeout(8)->timeout(20)->get(self::host($sandbox) . "/validator/api/{$api}", $query + ['store_id' => $id, 'store_passwd' => $password, 'v' => 1, 'format' => 'json']);
    }

    /**
     * What became of these payments, many asked at once: first each by our number, then those with money are validated.
     *
     * @param  Collection<int,OnlinePayment>  $payments
     * @return array<int,array{state:string, data?:array}>  by payment id; state: paid | failed | none | silent
     */
    public function check(Collection $payments): array
    {
        $out = [];
        $found = [];

        foreach ($this->together($payments, 'merchantTransIDvalidationAPI.php', fn ($p) => ['tran_id' => $p->tran_id]) as $id => $r) {
            if ($r === null || ($r['APIConnect'] ?? '') !== 'DONE') {
                $out[$id] = ['state' => 'silent'];
                continue;
            }

            // one number may have been tried more than once: a try that worked decides
            $tries = collect($r['element'] ?? [])->filter(fn ($e) => is_array($e));
            $good = $tries->first(fn ($e) => in_array($e['status'] ?? '', ['VALID', 'VALIDATED'], true) && filled($e['val_id'] ?? null));
            $good ? $found[$id] = $good['val_id'] : $out[$id] = ['state' => $tries->contains(fn ($e) => in_array($e['status'] ?? '', ['FAILED', 'CANCELLED', 'EXPIRED'], true)) ? 'failed' : 'none'];
        }

        $left = $payments->filter(fn ($p) => isset($found[$p->id]));

        foreach ($this->together($left, 'validationserverAPI.php', fn ($p) => ['val_id' => $found[$p->id]]) as $id => $r) {
            $p = $left->firstWhere('id', $id);
            $out[$id] = match (true) {
                $r === null || ($r['APIConnect'] ?? '') !== 'DONE' => ['state' => 'silent'],
                in_array($r['status'] ?? '', ['VALID', 'VALIDATED'], true) && ($r['tran_id'] ?? '') === $p->tran_id => ['state' => 'paid', 'data' => [
                    'amount' => Money::paisa($r['amount'] ?? 0), 'store_amount' => is_numeric($r['store_amount'] ?? null) ? Money::paisa($r['store_amount']) : null,
                    'currency' => (string) ($r['currency_type'] ?? ''), 'bank_tran_id' => (string) ($r['bank_tran_id'] ?? ''), 'card_type' => (string) ($r['card_type'] ?? ''),
                    'risky' => (string) ($r['risk_level'] ?? '0') === '1']],
                default => ['state' => 'none'],
            };
        }

        return $out;
    }

    /** @return array<int,?array> the answers by payment id; null when there was none */
    private function together(Collection $payments, string $api, \Closure $query): array
    {
        $out = [];

        foreach ($payments->chunk(self::TOGETHER) as $part) {
            $answers = Http::pool(fn (Pool $pool) => $part->map(fn ($p) => $this->ask($pool->as((string) $p->id), $p->sandbox, $api, $query($p)))->all(), self::TOGETHER);

            foreach ($part as $p) {
                $r = $answers[(string) $p->id] ?? null;
                $out[$p->id] = $r instanceof Response && $r->successful() && is_array($r->json()) ? $r->json() : null;
            }
        }

        return $out;
    }
}
