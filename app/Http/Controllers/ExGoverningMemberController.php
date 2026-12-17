<?php

namespace App\Http\Controllers;

use App\Models\ExGoverningMember;

/** The former governing body: the public page, and Website Management → Ex Governing Body. */
class ExGoverningMemberController extends FounderDonorController
{
    protected function model(): string
    {
        return ExGoverningMember::class;
    }

    protected function page(): array
    {
        return [
            'title' => 'Ex Governing Body', 'route' => 'ex-governing-body', 'url' => '/ex-governing-body', 'folder' => 'website/ex-governing',
            'kindLabel' => 'Position', 'sinceLabel' => 'Term (optional)', 'sincePlaceholder' => '2015 – 2018',
            'designationPlaceholder' => 'Businessman, Advocate, Professor…', 'contribution' => false,
        ];
    }
}
