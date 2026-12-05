<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Controllers\Controller;
use App\Models\Certificates\Issue;
use App\Services\Certificates\Issuer;
use App\Services\IdCards\CardPeople;
use Inertia\Inertia;

/** What anyone holding a certificate's address (or scanning its QR code) sees: whether it is genuine, and its online copy. */
class PublicController extends Controller
{
    public function show(string $token, Issuer $issuer, CardPeople $people)
    {
        $issue = Issue::with(['type:id,name', 'batch:id,layout'])->where('token', $token)->firstOrFail();
        $school = $people->school();
        $void = $issue->voided_at !== null;
        $copy = null;

        if (! $void && $issue->link_enabled) {
            // only what is actually printed on the sheet leaves the server: the record holds more about the person
            $layout = $issue->batch->layout;
            preg_match_all('/\{([A-Za-z_]{1,30})\}/', collect($layout['front']['elements'])->pluck('text')->implode(' '), $m);
            $keys = array_flip(array_merge($m[1], ['name', 'photo', 'logo', 'school_name', 'number', 'serial', 'verify']));
            $copy = ['layout' => $layout, 'data' => array_intersect_key($issuer->printable($issue, $school), $keys)];
        }

        return Inertia::render('Certificates/Public', [
            'certificate' => [
                'number' => $issue->number, 'type' => $issue->type?->name, 'name' => $issue->person_name,
                'issued' => $issue->issue_date->format('d M Y'), 'void' => $void,
            ],
            'copy'       => $copy,
            'schoolName' => $school['school_name'],
        ]);
    }
}
