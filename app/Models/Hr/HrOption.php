<?php

namespace App\Models\Hr;

use Illuminate\Database\Eloquent\Model;

/** One entry of a list the school keeps: designation, organizer, committee type, position or member category. */
class HrOption extends Model
{
    public const GROUPS = [
        'teacher_designation' => 'Teacher designations', 'staff_designation' => 'Staff designations', 'organizer' => 'Training organizers',
        'committee_type' => 'Committee types', 'position' => 'Committee positions', 'member_category' => 'Member categories',
    ];

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'is_single' => 'boolean', 'links_teacher' => 'boolean', 'is_head' => 'boolean', 'term_months' => 'integer', 'remind_days' => 'integer'];

    /** the entries of a group for a form: the active ones, plus the one a record already uses */
    public static function choices(string $group, ?int $keep = null)
    {
        return static::where('group', $group)->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $keep))
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'term_months', 'is_single', 'links_teacher']);
    }
}
