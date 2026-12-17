<?php

namespace App\Http\Controllers;

use App\Models\GoverningMember;

/** The governing body: the public page, and Website Management → Governing Body. Works as the founder list does. */
class GoverningMemberController extends FounderDonorController
{
    protected function model(): string
    {
        return GoverningMember::class;
    }

    protected function page(): array
    {
        return [
            'title' => 'Governing Body', 'route' => 'governing-body', 'url' => '/governing-body', 'folder' => 'website/governing',
            'kindLabel' => 'Position', 'sinceLabel' => 'Term (optional)', 'sincePlaceholder' => '2025 – 2027',
            'designationPlaceholder' => 'Businessman, Advocate, Professor…', 'contribution' => false,
        ];
    }
}
