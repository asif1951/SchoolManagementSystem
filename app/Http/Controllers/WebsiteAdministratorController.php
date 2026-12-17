<?php

namespace App\Http\Controllers;

use App\Models\WebsiteAdministrator;

/** The administrators: the public page, and Website Management → Administrators. */
class WebsiteAdministratorController extends FounderDonorController
{
    protected function model(): string
    {
        return WebsiteAdministrator::class;
    }

    protected function page(): array
    {
        return [
            'title' => 'Administrators', 'route' => 'administrators', 'url' => '/administrators', 'folder' => 'website/administrators',
            'kindLabel' => 'Position', 'sinceLabel' => 'Since (optional)', 'sincePlaceholder' => '2020',
            'designationPlaceholder' => 'MBA, M.Ed…', 'contribution' => false,
        ];
    }
}
