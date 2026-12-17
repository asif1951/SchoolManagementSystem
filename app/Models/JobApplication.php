<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One application for a job circular. Its CV and photo are on the private disk. */
class JobApplication extends Model
{
    public const STATUSES = ['new', 'shortlisted', 'interview', 'selected', 'rejected'];

    protected $fillable = ['job_circular_id', 'application_no', 'name', 'phone', 'email', 'address', 'education', 'experience', 'message', 'cv', 'photo', 'status', 'note', 'ip'];

    public function circular()
    {
        return $this->belongsTo(JobCircular::class, 'job_circular_id');
    }
}
