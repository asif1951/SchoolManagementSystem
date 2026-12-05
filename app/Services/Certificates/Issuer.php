<?php

namespace App\Services\Certificates;

use App\Models\AuditLog;
use App\Models\Certificates\Batch;
use App\Models\Certificates\Issue;
use App\Models\Certificates\Type;
use App\Models\User;
use App\Services\IdCards\CardPeople;
use App\Support\Serial;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Issuing certificates. Every one gets a number (TST-2026-00001 …) that is never used again. */
class Issuer
{
    public const BLANK = '__________';

    public function __construct(private CardPeople $people)
    {
    }

    public function issue(Type $type, Collection $people, array $layout, string $templateName, string $title, string $body, string $note, ?string $date, User $by): Batch
    {
        $issued = $date ? Carbon::parse($date) : now();
        $school = $this->people->school();

        return DB::transaction(function () use ($type, $people, $layout, $templateName, $title, $body, $note, $issued, $school, $by) {
            $batch = Batch::create([
                'type_id' => $type->id, 'template_name' => $templateName, 'layout' => $layout, 'issue_date' => $issued->toDateString(), 'issued_by' => $by->id,
            ]);

            foreach ($people as $p) {
                $number = Serial::format($type->code, $issued->year, Serial::next("cert:{$type->id}:{$issued->year}"), 5);

                $data = $p['data'] + ['note' => $note];
                $data = array_merge($data, [
                    'number' => $number, 'serial' => $number, 'issue_date' => $issued->format('d M Y'), 'certificate_title' => $title, 'type_name' => $type->name,
                ]);
                // the wording is fixed now, with this person's details in it
                $data['body'] = $this->fill($body, $data + $school);

                Issue::create([
                    'batch_id' => $batch->id, 'type_id' => $type->id, 'number' => $number, 'audience' => $type->audience,
                    'person_id' => $p['person_id'], 'person_name' => $p['name'], 'person_code' => $p['code'], 'person_detail' => mb_substr($p['detail'], 0, 200),
                    'data' => $data, 'issue_date' => $issued->toDateString(), 'token' => Str::random(40),
                ]);
            }

            AuditLog::record($batch, 'issued', ['type' => $type->name, 'certificates' => $people->count()], $by->id);

            return $batch;
        });
    }

    /** "{name}" and friends replaced; a detail nobody entered shows as a line to be written on */
    public function fill(string $text, array $data): string
    {
        return preg_replace_callback('/\{([A-Za-z_]{1,30})\}/', fn ($m) => array_key_exists($m[1], $data) && (string) $data[$m[1]] !== '' ? (string) $data[$m[1]] : self::BLANK, $text);
    }

    /** what the sheet prints: the details as issued, the school's present name and logo, and the address of the online copy */
    public function printable(Issue $issue, array $school): array
    {
        return $issue->data + $school + ['verify' => route('certificate.verify', $issue->token)];
    }

    public function void(Issue $issue, User $by, string $reason): void
    {
        if ($issue->voided_at) {
            return;
        }

        $issue->update(['voided_at' => now(), 'void_reason' => $reason]);
        AuditLog::record($issue, 'voided', ['number' => $issue->number, 'reason' => $reason], $by->id);
    }
}
