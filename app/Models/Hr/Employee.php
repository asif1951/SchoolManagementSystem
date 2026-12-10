<?php

namespace App\Models\Hr;

use App\Models\Subject;
use App\Models\User;
use App\Support\PersonId;
use Illuminate\Database\Eloquent\Model;

/** A teacher or a member of staff. Never deleted: people move between current and old by their status. */
class Employee extends Model
{
    public const LEFT = ['retired' => 'Retired', 'transferred' => 'Transferred', 'resigned' => 'Resigned'];

    /** only people with hr.salary see or change these */
    public const MONEY = ['pay_grade', 'basic_salary', 'mpo_amount', 'school_allowance', 'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_no'];

    protected $guarded = ['id', 'uid'];

    protected $casts = ['education' => 'array', 'date_of_birth' => 'date:Y-m-d', 'joining_date' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d',
        'user_id' => 'integer', 'show_on_website' => 'boolean', 'website_contact' => 'boolean'];

    protected static function booted(): void
    {
        // the permanent 8-digit ID: shared with the login account of the same email when there is one
        static::creating(function (Employee $e) {
            if (blank($e->uid)) {
                $uid = $e->user_id ? User::whereKey($e->user_id)->value('uid') : ($e->email ? User::where('email', $e->email)->value('uid') : null);
                $uid = $uid && static::where('uid', $uid)->exists() ? null : $uid;
                $e->uid = $uid ?: PersonId::next($e->kind === 'teacher' ? PersonId::TEACHER : PersonId::STAFF);
            }
        });
    }

    /** the login, when this person has one */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** the name every other module shows */
    public function getNameAttribute(): string
    {
        return (string) ($this->attributes['name_en'] ?? '');
    }

    /** current teachers: the only people who can be given classes, subjects and periods */
    public function scopeTeachers($q)
    {
        return $q->where('kind', 'teacher')->where('status', 'active');
    }

    /** what a record still needs before leave and the like can be worked out */
    public function getIncompleteAttribute(): bool
    {
        return ! ($this->gender && $this->phone && $this->designation_id && $this->joining_date);
    }

    /**
     * The people shown on the public website, in the school's order. The mobile and email are published only when the
     * record says so.
     *
     * @return \Illuminate\Support\Collection<int,array>
     */
    public static function website()
    {
        $year = (int) now()->year;

        return static::query()->with(['designation:id,name', 'subject:id,name'])->where('show_on_website', true)->where('status', 'active')
            ->orderBy('website_order')->orderBy('name_en')->orderBy('id')->get()
            ->map(function (Employee $e) use ($year) {
                $years = $e->joining_date ? $year - (int) $e->joining_date->format('Y') : 0;

                return ['id' => $e->id, 'name' => $e->name_en, 'photo' => $e->photo, 'designation' => $e->designation?->name, 'department' => $e->subject?->name,
                    'qualification' => collect($e->education)->pluck('degree')->filter()->implode(', ') ?: null, 'experience' => $years > 0 ? "{$years} years" : null,
                    'bio' => $e->bio, 'phone' => $e->website_contact ? $e->phone : null, 'email' => $e->website_contact ? $e->email : null, 'order' => $e->website_order];
            })->values();
    }

    /** id and name of current teachers, for the pickers of other modules */
    public static function teacherOptions()
    {
        return static::query()->teachers()->orderBy('name_en')->orderBy('id')->get(['id', 'name_en', 'email'])->map(fn (Employee $e) => ['id' => $e->id, 'name' => $e->name_en, 'email' => $e->email])->values();
    }

    /** teacherOptions() plus the active classes each one is class teacher of now, so the class form can show who is taken */
    public static function classTeacherOptions()
    {
        $open = \App\Models\ClassTeacherAssignment::query()->current()->get(['teacher_id', 'class_id']);
        $classes = \App\Models\SchoolClass::whereIn('id', $open->pluck('class_id'))->where('status', 'active')->get()->keyBy('id');
        $of = $open->groupBy('teacher_id');

        return static::teacherOptions()->map(fn (array $t) => $t + [
            'class_of' => ($of[$t['id']] ?? collect())->map(fn ($a) => $classes[$a->class_id] ?? null)->filter()
                ->sort([\App\Models\SchoolClass::class, 'compare'])
                ->map(fn ($c) => ['id' => $c->id, 'label' => $c->full_label, 'year' => (string) $c->academic_year])->values(),
        ]);
    }

    /** @return \Illuminate\Support\Collection<int,string> id => name */
    public static function names(iterable $ids)
    {
        return static::query()->whereIn('id', collect($ids)->filter()->unique()->values())->pluck('name_en', 'id');
    }

    /**
     * The HR record meant by a value: the record itself, or the one belonging to a login.
     *
     * @throws \InvalidArgumentException  when an account has no HR record
     */
    public static function of(Employee|User|null $who): ?self
    {
        if ($who instanceof User) {
            return static::where('user_id', $who->id)->first() ?? throw new \InvalidArgumentException("{$who->name} has no HR record. Add them under HR first.");
        }

        return $who;
    }

    public function designation()
    {
        return $this->belongsTo(HrOption::class, 'designation_id');
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function documents()
    {
        return $this->hasMany(EmployeeDocument::class)->latest('id');
    }

    public function trainings()
    {
        return $this->hasMany(Training::class)->orderByDesc('starts_on');
    }

    public function auditLabel(): string
    {
        return "{$this->name_en} ({$this->uid})";
    }
}
