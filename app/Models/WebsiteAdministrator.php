<?php

namespace App\Models;

/** One administrator of the school, as shown on the public website. */
class WebsiteAdministrator extends FounderDonor
{
    public const CATEGORIES = ['Administrator', 'Academic Coordinator', 'Administrative Officer', 'Office Manager', 'Accounts Officer', 'IT Officer', 'Other'];

    protected $table = 'website_administrators';
}
