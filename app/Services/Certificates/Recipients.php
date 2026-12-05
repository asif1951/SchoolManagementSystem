<?php

namespace App\Services\Certificates;

use App\Services\IdCards\CardPeople;
use Illuminate\Support\Collection;

/** Who a certificate can be given to, and the words that depend on the person. */
class Recipients
{
    public function __construct(private CardPeople $people)
    {
    }

    /** former students and old staff are included: testimonials and experience certificates are mostly for them */
    public function search(string $audience, ?int $classId, string $term): Collection
    {
        return $this->people->search($audience, $classId, $term, true)->map(fn ($p) => $this->worded($p));
    }

    public function find(string $audience, array $ids): Collection
    {
        return $this->people->find($audience, $ids, true)->map(fn ($p) => $this->worded($p));
    }

    /** people who are in no register: one per line, "Name" or "Name | detail" */
    public function typed(string $lines): Collection
    {
        return collect(preg_split('/\R/u', $lines))->map(fn ($l) => trim($l))->filter()->map(function ($line) {
            [$name, $detail] = array_map('trim', explode('|', $line, 2) + [1 => '']);
            $name = mb_substr($name, 0, 150);

            return $this->worded(['person_id' => null, 'name' => $name, 'code' => '', 'detail' => mb_substr($detail, 0, 200), 'data' => ['name' => $name, 'detail' => $detail]]);
        })->filter(fn ($p) => $p['name'] !== '')->values();
    }

    private function worded(array $person): array
    {
        $words = match (strtolower($person['data']['gender'] ?? '')) {
            'male' => ['son', 'he', 'his', 'him'],
            'female' => ['daughter', 'she', 'her', 'her'],
            default => ['son/daughter', 'he/she', 'his/her', 'him/her'],
        };

        $person['data'] += [
            'son_daughter' => $words[0], 'he_she' => $words[1], 'his_her' => $words[2], 'him_her' => $words[3],
            'He_She' => ucfirst($words[1]), 'His_Her' => ucfirst($words[2]),
        ];

        return $person;
    }
}
