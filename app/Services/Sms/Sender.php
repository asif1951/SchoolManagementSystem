<?php

namespace App\Services\Sms;

use App\Jobs\SendSmsMessage;
use App\Models\Sms\Gateway;
use App\Models\Sms\Message;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Hands each message to its gateway exactly once.
 * A message is taken (status "sending") under a lock before anything is sent, so two workers or a double click can never
 * send it twice. A busy gateway or a lost connection is tried again later (1, 5, then 15 minutes); a refusal is final.
 */
final class Sender
{
    public const MAX_ATTEMPTS = 4;
    private const BACKOFF = [1, 5, 15];

    public function __construct(private Client $client)
    {
    }

    public function deliver(int $id): void
    {
        $m = DB::transaction(function () use ($id) {
            $m = Message::whereKey($id)->lockForUpdate()->first();
            if (! $m || $m->status !== 'pending' || ($m->next_attempt_at && $m->next_attempt_at->isFuture())) {
                return null;
            }
            $m->update(['status' => 'sending', 'attempts' => $m->attempts + 1]);

            return $m;
        });

        if (! $m) {
            return;
        }

        $g = $m->gateway_id ? Gateway::find($m->gateway_id) : null;
        if (! $g || ! $g->is_active) {
            $m->update(['status' => 'failed', 'error' => 'The gateway is missing or switched off.']);

            return;
        }

        // a gateway's own limit: over it, wait for the next minute (the attempt is not used up)
        $key = 'sms:rate:' . $g->id . ':' . now()->format('YmdHi');
        Cache::add($key, 0, 120);
        if ($g->rate_per_minute > 0 && Cache::increment($key) > $g->rate_per_minute) {
            $m->update(['status' => 'pending', 'attempts' => $m->attempts - 1, 'next_attempt_at' => now()->addMinute()->startOfMinute(), 'queued_at' => null]);

            return;
        }

        $r = $this->client->send($g, $m->phone, $m->body, $m->id);

        if ($r['ok']) {
            $m->update(['status' => 'sent', 'sent_at' => now(), 'provider_message_id' => $r['id'], 'error' => null, 'cost' => $m->segments * (float) $g->price_per_segment]);

            return;
        }

        if ($r['temporary'] && $m->attempts < self::MAX_ATTEMPTS) {
            $m->update(['status' => 'pending', 'error' => $r['error'], 'next_attempt_at' => now()->addMinutes(self::BACKOFF[$m->attempts - 1] ?? 15), 'queued_at' => null]);

            return;
        }

        $m->update(['status' => 'failed', 'error' => $r['error']]);
    }

    /** put messages on the queue; a few go out at once after the page has answered, so no worker is needed for them */
    public static function queue(array $ids): void
    {
        if (! $ids) {
            return;
        }
        foreach (array_chunk($ids, 500) as $chunk) {
            Message::whereIn('id', $chunk)->update(['queued_at' => now()]);
        }

        if (count($ids) <= 15) {
            foreach ($ids as $id) {
                SendSmsMessage::dispatchAfterResponse($id);
            }

            return;
        }

        foreach (array_chunk($ids, 500) as $chunk) {
            app('queue')->bulk(array_map(fn ($id) => new SendSmsMessage($id), $chunk));
        }
    }
}
