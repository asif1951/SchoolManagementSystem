<?php

namespace App\Services\Sms;

use App\Models\Sms\Gateway;
use App\Models\Sms\Log;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

/**
 * Talks to any HTTP gateway from its settings (url, fields, how to read the answer), so a new provider needs no code.
 * The "log" gateway sends nothing: it is for trying the screens. Keys never leave this class except inside the request.
 */
final class Client
{
    /** @return array{ok:bool, temporary:bool, id:?string, error:?string, http:?int} */
    public function send(Gateway $g, string $phone, string $message, ?int $messageId = null, string $kind = 'send'): array
    {
        if ($g->driver === 'log') {
            $this->log($g, $messageId, $kind, 200, 'Test gateway: nothing was sent.');

            return ['ok' => true, 'temporary' => false, 'id' => 'LOG-' . bin2hex(random_bytes(6)), 'error' => null, 'http' => 200];
        }

        try {
            $r = $this->request($g, $g->http_method, (string) $g->api_url, $this->fields($g, ['to' => $phone, 'message' => $message, 'sender' => (string) $g->sender_id]));
        } catch (ConnectionException $e) {
            $this->log($g, $messageId, $kind, null, 'No answer: ' . $this->redact($g, $e->getMessage()));

            return ['ok' => false, 'temporary' => true, 'id' => null, 'error' => 'The gateway did not answer.', 'http' => null];
        } catch (\Throwable $e) {
            $this->log($g, $messageId, $kind, null, 'Error: ' . $this->redact($g, $e->getMessage()));

            return ['ok' => false, 'temporary' => false, 'id' => null, 'error' => 'The gateway settings are not usable.', 'http' => null];
        }

        $body = $r->body();
        $json = $r->json();
        $this->log($g, $messageId, $kind, $r->status(), $this->redact($g, $body));

        if ($r->status() === 429 || $r->serverError()) {
            return ['ok' => false, 'temporary' => true, 'id' => null, 'error' => 'The gateway is busy (HTTP ' . $r->status() . ').', 'http' => $r->status()];
        }

        $accepted = $r->successful();
        if ($accepted && filled($g->success_path)) {
            $got = Arr::get(is_array($json) ? $json : [], $g->success_path);
            $want = array_filter(array_map('trim', explode(',', (string) $g->success_values)), 'strlen');
            $accepted = $want ? in_array(strtolower((string) (is_bool($got) ? ($got ? 'true' : 'false') : $got)), array_map('strtolower', $want), true) : $got !== null;
        }

        if (! $accepted) {
            $why = filled($g->error_path) && is_array($json) ? Arr::get($json, $g->error_path) : null;

            return ['ok' => false, 'temporary' => false, 'id' => null, 'error' => mb_substr($this->redact($g, (string) ($why ?: 'Refused by the gateway (HTTP ' . $r->status() . ').')), 0, 250), 'http' => $r->status()];
        }

        $id = filled($g->id_path) && is_array($json) ? Arr::get($json, $g->id_path) : null;

        return ['ok' => true, 'temporary' => false, 'id' => $id !== null ? mb_substr((string) $id, 0, 100) : null, 'error' => null, 'http' => $r->status()];
    }

    /** the money or messages left, if the provider says */
    public function balance(Gateway $g): array
    {
        if ($g->driver === 'log') {
            return ['ok' => true, 'value' => null, 'error' => 'The test gateway has no balance.'];
        }
        if (blank($g->balance_url)) {
            return ['ok' => false, 'value' => null, 'error' => 'This gateway has no balance address set.'];
        }
        try {
            $r = $this->request($g, 'GET', $g->balance_url, []);
        } catch (\Throwable $e) {
            $this->log($g, null, 'balance', null, $this->redact($g, $e->getMessage()));

            return ['ok' => false, 'value' => null, 'error' => 'The gateway did not answer.'];
        }
        $this->log($g, null, 'balance', $r->status(), $this->redact($g, $r->body()));
        $json = $r->json();
        $v = filled($g->balance_path) && is_array($json) ? Arr::get($json, $g->balance_path) : trim($r->body());

        if (! $r->successful() || ! is_numeric($v)) {
            return ['ok' => false, 'value' => null, 'error' => 'The answer has no balance number.'];
        }
        $g->update(['balance' => (float) $v, 'balance_checked_at' => now()]);

        return ['ok' => true, 'value' => (float) $v, 'error' => null];
    }

    /** the real state of one message, for gateways that can be asked: delivered | failed | null (not known yet) */
    public function status(Gateway $g, string $providerId): ?string
    {
        if (blank($g->status_url) || blank($g->status_path)) {
            return null;
        }
        try {
            $r = $this->request($g, 'GET', str_replace('{id}', rawurlencode($providerId), $g->status_url), []);
        } catch (\Throwable) {
            return null;
        }
        $this->log($g, null, 'status', $r->status(), $this->redact($g, $r->body()));

        return $r->successful() && is_array($r->json()) ? self::read($g, (string) Arr::get($r->json(), $g->status_path)) : null;
    }

    /** a state word of the provider as one of ours */
    public static function read(Gateway $g, string $word): ?string
    {
        $in = fn (?string $list) => in_array(strtolower(trim($word)), array_map(fn ($v) => strtolower(trim($v)), explode(',', (string) $list)), true);

        return $word === '' ? null : ($in($g->delivered_values) ? 'delivered' : ($in($g->failed_values) ? 'failed' : null));
    }

    private function request(Gateway $g, string $method, string $url, array $fields): Response
    {
        $url = $this->put($url, $g, true);
        $http = Http::timeout(15)->connectTimeout(8)->acceptJson();
        $http = $this->authorise($http, $g);
        $method = strtoupper($method);

        if ($method === 'GET' || $g->body_format === 'query') {
            return $method === 'GET' ? $http->get($url, $fields) : $http->withQueryParameters($fields)->send($method, $url);
        }

        return $g->body_format === 'json' ? $http->asJson()->post($url, $fields) : $http->asForm()->post($url, $fields);
    }

    private function authorise(PendingRequest $http, Gateway $g): PendingRequest
    {
        return match ($g->auth) {
            'basic'  => $http->withBasicAuth((string) $g->api_key, (string) $g->api_secret),
            'bearer' => $http->withToken((string) $g->api_key),
            default  => $http,
        };
    }

    /** field => value from the saved "params" JSON, with {to} {message} {sender} {api_key} {secret} filled */
    private function fields(Gateway $g, array $values): array
    {
        $map = json_decode((string) $g->params, true);
        $map = is_array($map) ? $map : [];
        $out = [];

        foreach ($map as $field => $template) {
            $out[$field] = is_string($template) ? $this->put($template, $g, false, $values) : $template;
        }

        return $out;
    }

    private function put(string $text, Gateway $g, bool $encode = false, array $values = []): string
    {
        $all = $values + ['api_key' => (string) $g->api_key, 'secret' => (string) $g->api_secret, 'sender' => (string) $g->sender_id];

        return preg_replace_callback('/\{(to|message|sender|api_key|secret)\}/', fn ($m) => isset($all[$m[1]]) ? ($encode ? rawurlencode($all[$m[1]]) : $all[$m[1]]) : $m[0], $text);
    }

    /** the keys removed from anything that is written down or shown */
    public function redact(Gateway $g, string $text): string
    {
        foreach ([$g->api_key, $g->api_secret] as $secret) {
            if (is_string($secret) && strlen($secret) >= 4) {
                $text = str_ireplace([$secret, rawurlencode($secret)], '***', $text);
            }
        }

        return $text;
    }

    public function log(Gateway $g, ?int $messageId, string $kind, ?int $http, string $summary): void
    {
        Log::create(['message_id' => $messageId, 'gateway_id' => $g->id, 'kind' => $kind, 'http_status' => $http, 'summary' => mb_substr($summary, 0, 1000), 'created_at' => now()]);
    }
}
