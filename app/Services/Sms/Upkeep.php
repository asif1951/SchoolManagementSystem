<?php

namespace App\Services\Sms;

use App\Models\Sms\Gateway;
use App\Models\Sms\Message;

/** Every minute: scheduled messages that are due go out, lost jobs are queued again, stuck ones are closed, receipts are asked for. */
final class Upkeep
{
    public function __construct(private Client $client)
    {
    }

    public function run(): array
    {
        $out = ['released' => 0, 'requeued' => 0, 'stuck' => 0, 'checked' => 0];

        // scheduled and due
        Message::where('status', 'scheduled')->where('scheduled_at', '<=', now())->limit(5000)->update(['status' => 'pending', 'queued_at' => null]);

        // waiting and not on the queue (just released, retry time reached, or the job was lost)
        $ids = Message::where('status', 'pending')->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('queued_at')->orWhere('queued_at', '<', now()->subMinutes(10)))->limit(5000)->pluck('id')->all();
        $out['requeued'] = count($ids);
        Sender::queue($ids);

        // a worker that died while sending: we cannot know whether it went, so it is not sent again
        $out['stuck'] = Message::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(15))
            ->update(['status' => 'failed', 'error' => 'Interrupted while sending; not sent again to avoid a double message. Check with the gateway.']);

        // ask the gateways that can be asked what happened to what they accepted
        foreach (Gateway::where('is_active', true)->whereNotNull('status_url')->get() as $g) {
            $rows = Message::where('gateway_id', $g->id)->where('status', 'sent')->whereNotNull('provider_message_id')->where('sent_at', '<=', now()->subMinutes(2))->where('sent_at', '>=', now()->subDays(3))->orderBy('id')->limit(100)->get();
            foreach ($rows as $m) {
                $state = $this->client->status($g, $m->provider_message_id);
                $out['checked']++;
                if ($state) {
                    self::apply($m, $state);
                }
            }
        }

        return $out;
    }

    /** a delivery receipt or a status answer: only a real "delivered" or "failed" changes the state */
    public static function apply(Message $m, string $state, ?string $why = null): void
    {
        if ($state === 'delivered' && $m->status !== 'delivered') {
            $m->update(['status' => 'delivered', 'delivered_at' => now(), 'error' => null]);
        } elseif ($state === 'failed' && ! in_array($m->status, ['delivered', 'failed'], true)) {
            $m->update(['status' => 'failed', 'error' => $why ?: 'The network reported that it was not delivered.']);
        }
    }
}
