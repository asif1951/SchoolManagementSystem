<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One founder or donor of the school. */
class FounderDonor extends Model
{
    public const CATEGORIES = ['Founder', 'Co-Founder', 'Donor', 'Life Donor', 'Land Donor', 'Other'];

    protected $fillable = ['name', 'category', 'designation', 'contribution', 'since', 'body', 'photo', 'position', 'published', 'created_by'];

    protected $casts = ['published' => 'boolean', 'position' => 'integer'];
}
