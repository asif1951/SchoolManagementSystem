<?php

namespace App\Services\IdCards;

use App\Models\AuditLog;
use App\Models\IdCards\Card;
use App\Models\IdCards\CardBatch;
use App\Models\User;
use App\Support\Serial;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Issuing cards. Every card gets a serial (ID-2026-00001 …) that is never used again. */
class CardIssuer
{
    public function __construct(private CardPeople $people)
    {
    }

    public function issue(string $type, array $ids, array $layout, string $designName, ?int $designId, ?string $issueDate, ?string $validUntil, User $by): CardBatch
    {
        $people = $this->people->find($type, $ids);

        if ($people->isEmpty()) {
            throw ValidationException::withMessages(['ids' => 'None of the chosen people can be given a card.']);
        }

        $issued = $issueDate ? Carbon::parse($issueDate) : now();

        return DB::transaction(function () use ($type, $people, $layout, $designName, $designId, $issued, $validUntil, $by) {
            $batch = CardBatch::create([
                'type'        => $type,
                'design_id'   => $designId,
                'design_name' => $designName,
                'layout'      => $layout,
                'issue_date'  => $issued->toDateString(),
                'valid_until' => $validUntil,
                'issued_by'   => $by->id,
            ]);

            foreach ($people as $p) {
                $serial = Serial::format('ID', $issued->year, Serial::next("idcard:{$issued->year}"), 5);

                Card::create([
                    'batch_id'      => $batch->id,
                    'serial'        => $serial,
                    'type'          => $type,
                    'person_id'     => $p['person_id'],
                    'person_name'   => $p['name'],
                    'person_code'   => $p['code'],
                    'person_detail' => mb_substr($p['detail'], 0, 200),
                    'data'          => $p['data'] + [
                        'serial'      => $serial,
                        'issue_date'  => $issued->format('d M Y'),
                        'valid_until' => $batch->valid_until?->format('d M Y') ?? '',
                    ],
                ]);
            }

            AuditLog::record($batch, 'issued', ['type' => $type, 'cards' => $people->count(), 'design' => $designName], $by->id);

            return $batch;
        });
    }

    public function void(Card $card, User $by, string $reason): void
    {
        if ($card->voided_at) {
            return;
        }

        $card->update(['voided_at' => now(), 'void_reason' => $reason]);
        AuditLog::record($card, 'voided', ['serial' => $card->serial, 'reason' => $reason], $by->id);
    }
}
