<?php

namespace App\Models;

/** One member of the governing body, as shown on the public website. Same shape as a founder or donor. */
class GoverningMember extends FounderDonor
{
    public const CATEGORIES = ['Chairman', 'Vice Chairman', 'Member Secretary', 'Founder Member', 'Donor Member', 'Guardian Member', 'Teacher Representative', 'Member', 'Other'];

    protected $table = 'governing_members';
}
