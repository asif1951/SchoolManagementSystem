<?php

namespace App\Services\Sms;

use App\Models\Sms\Batch;
use App\Models\Sms\Gateway;
use App\Models\Sms\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Makes the messages of one send action (filled in per person) and puts them on their way. */
final class Outbox
{
    public static function defaultGateway(): ?Gateway
    {
        return Gateway::where('is_active', true)->orderByDesc('is_default')->orderBy('id')->first();
    }

    /**
     * @param iterable<array> $rows  from Recipients: name, phone, type, id, student
     * @param array $o  body, category_id, template_id, gateway_id, scheduled_at (UTC Carbon|null), user_id, source, token, ctx (Context), extra (per row callable)
     * @return array{batch: Batch, created: int, again: bool}
     */
    public function make(iterable $rows, array $o): array
    {
        $token = $o['token'] ?? bin2hex(random_bytes(20));
        if ($old = Batch::where('token', $token)->first()) {
            return ['batch' => $old, 'created' => 0, 'again' => true];
        }

        $ctx = $o['ctx'] ?? new Context();
        $when = $o['scheduled_at'] ?? null;
        $status = $when && $when->isFuture() ? 'scheduled' : 'pending';
        $now = now();
        $created = 0;

        $batch = DB::transaction(function () use ($rows, $o, $token, $ctx, $when, $status, $now, &$created) {
            $batch = Batch::create(['token' => $token, 'source' => $o['source'] ?? 'manual', 'category_id' => $o['category_id'] ?? null, 'gateway_id' => $o['gateway_id'], 'scheduled_at' => $status === 'scheduled' ? $when : null, 'user_id' => $o['user_id'] ?? null, 'created_at' => $now]);
            $price = (float) Gateway::whereKey($o['gateway_id'])->value('price_per_segment');
            $buffer = [];

            foreach ($rows as $r) {
                $values = $r['student'] ? $ctx->forStudent($r['student'], $o['extra'] ?? []) : $ctx->forPerson($r['name'], $o['extra'] ?? []);
                $body = Text::fill($o['body'], $values);
                [$segments] = Text::segments($body);
                $buffer[] = [
                    'batch_id' => $batch->id, 'gateway_id' => $o['gateway_id'], 'category_id' => $o['category_id'] ?? null, 'template_id' => $o['template_id'] ?? null,
                    'recipient_type' => $r['type'], 'recipient_id' => $r['id'], 'recipient_name' => mb_substr((string) $r['name'], 0, 150), 'phone' => $r['phone'], 'body' => $body, 'segments' => max(1, $segments),
                    'cost' => $price > 0 ? $price * max(1, $segments) : null, 'status' => $status, 'scheduled_at' => $status === 'scheduled' ? $when : null, 'dedupe_key' => $r['dedupe'] ?? null,
                    'source' => $o['source'] ?? 'manual', 'user_id' => $o['user_id'] ?? null, 'created_at' => $now, 'updated_at' => $now,
                ];
                if (count($buffer) >= 500) {
                    $created += $this->insert($buffer);
                    $buffer = [];
                }
            }
            $created += $this->insert($buffer);
            $batch->update(['total' => $created]);

            return $batch;
        });

        if ($status === 'pending') {
            Sender::queue(Message::where('batch_id', $batch->id)->where('status', 'pending')->pluck('id')->all());
        }

        return ['batch' => $batch, 'created' => $created, 'again' => false];
    }

    /** insertOrIgnore: a message with a dedupe key that already exists is simply not made again */
    private function insert(array $rows): int
    {
        return $rows ? DB::table('sms_messages')->insertOrIgnore($rows) : 0;
    }

    public static function utc(?string $local): ?Carbon
    {
        return $local ? Carbon::parse($local, 'Asia/Dhaka')->utc() : null;
    }
}
