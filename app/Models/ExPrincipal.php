<?php

namespace App\Models;

/** A former principal or head teacher, as shown on the public website. */
class ExPrincipal extends FounderDonor
{
    public const CATEGORIES = ['Principal', 'Acting Principal', 'Head Teacher', 'Acting Head Teacher', 'Other'];

    protected $table = 'ex_principals';
}
