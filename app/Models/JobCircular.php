<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One job the school is hiring for. On the website while it is published and its last date has not passed. */
class JobCircular extends Model
{
    public const TYPES = ['Full time', 'Part time', 'Contractual', 'Guest'];

    public const GENDERS = ['Any', 'Male', 'Female'];

    protected $fillable = ['title', 'department', 'job_type', 'vacancy', 'gender', 'age_limit', 'experience', 'salary', 'location', 'fee',
        'interview', 'education', 'responsibilities', 'requirements', 'how_to_apply', 'deadline', 'file', 'online_apply', 'published', 'created_by'];

    protected $casts = [
        'vacancy'      => 'integer',
        'deadline'     => 'date:Y-m-d',
        'online_apply' => 'boolean',
        'published'    => 'boolean',
    ];

    public function applications()
    {
        return $this->hasMany(JobApplication::class);
    }

    /** what a visitor may see and apply for; the last date itself still counts */
    public function scopeOpen($q)
    {
        return $q->where('published', true)->where('deadline', '>=', now('Asia/Dhaka')->toDateString());
    }
}
