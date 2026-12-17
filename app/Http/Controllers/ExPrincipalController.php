<?php

namespace App\Http\Controllers;

use App\Models\ExPrincipal;

/** The former principals: the public page, and Website Management → Our Ex Principals. */
class ExPrincipalController extends FounderDonorController
{
    protected function model(): string
    {
        return ExPrincipal::class;
    }

    protected function page(): array
    {
        return [
            'title' => 'Our Ex Principals', 'route' => 'ex-principals', 'url' => '/ex-principals', 'folder' => 'website/ex-principals',
            'kindLabel' => 'Position', 'sinceLabel' => 'Served (optional)', 'sincePlaceholder' => '2010 – 2018',
            'designationPlaceholder' => 'M.A., B.Ed…', 'contribution' => false,
        ];
    }
}
