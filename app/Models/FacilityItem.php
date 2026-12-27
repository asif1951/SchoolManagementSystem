<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One entry of a Facilities page. On the website while it is published. */
class FacilityItem extends Model
{
    /** the pages of the Facilities menu: address => heading */
    public const KINDS = [
        'playground' => 'Playground',
        'physics-lab' => 'Physics Lab',
        'chemistry-lab' => 'Chemistry Lab',
        'biology-lab' => 'Biology Lab',
        'ict-lab' => 'ICT Lab',
        'extra-activities' => 'Extra Activities',
        'auditorium' => 'Auditorium',
        'transport' => 'Transport',
        'hostel' => 'Hostel',
    ];

    protected $fillable = ['kind', 'title', 'body', 'photos', 'published'];

    protected $casts = ['photos' => 'array', 'published' => 'boolean'];
}
