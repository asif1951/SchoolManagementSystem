<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

class Committee extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['formed_on' => 'date:Y-m-d', 'term_starts_on' => 'date:Y-m-d', 'term_ends_on' => 'date:Y-m-d', 'dissolved_on' => 'date:Y-m-d'];

    public function type()
    {
        return $this->belongsTo(HrOption::class, 'type_id');
    }

    public function members()
    {
        return $this->hasMany(CommitteeMember::class);
    }

    public function meetings()
    {
        return $this->hasMany(Meeting::class)->orderByDesc('held_on')->orderByDesc('id');
    }

    public static function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    /** an active committee whose term is over counts as expired without anyone changing it */
    public function state(): string
    {
        return $this->status === 'active' && $this->term_ends_on->toDateString() < self::today() ? 'expired' : $this->status;
    }

    public function daysLeft(): int
    {
        return (int) \Illuminate\Support\Carbon::parse(self::today())->diffInDays($this->term_ends_on->toDateString(), false);
    }

    public function scopeCurrent($q)
    {
        return $q->where('status', 'active')->where('term_ends_on', '>=', self::today());
    }

    public function auditLabel(): string
    {
        return ($this->type?->name ?? 'Committee') . ' ' . $this->term_starts_on?->format('Y') . '–' . $this->term_ends_on?->format('Y');
    }
}
