<?php

namespace App\Models\Hr;

use App\Models\Subject;
use App\Models\User;
use App\Support\PersonId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** A teacher or a member of staff. Never deleted: people move between current and old by their status. */
class Employee extends Model
{
    public const LEFT = ['retired' => 'Retired', 'transferred' => 'Transferred', 'resigned' => 'Resigned'];

    /** only people with hr.salary see or change these */
    public const MONEY = ['pay_grade', 'basic_salary', 'mpo_amount', 'school_allowance', 'bank_name', 'bank_branch', 'bank_account_name', 'bank_account_no'];

    /** the private details a record may choose to publish on its website profile */
    public const WEBSITE_FIELDS = ['phone', 'email', 'date_of_birth', 'father_name', 'mother_name', 'present_address', 'permanent_address', 'nid'];

    protected $guarded = ['id', 'uid'];

    protected $casts = ['website_fields' => 'array', 'education' => 'array', 'date_of_birth' => 'date:Y-m-d', 'joining_date' => 'date:Y-m-d', 'left_on' => 'date:Y-m-d',
        'user_id' => 'integer', 'show_on_website' => 'boolean', 'website_contact' => 'boolean'];

    protected static function booted(): void
    {
        $fresh = function () {
            \Illuminate\Support\Facades\Cache::forget('home.teachers.v3');
            \Illuminate\Support\Facades\Cache::forget('about.teachers.v5');
        };
        static::saved($fresh);
        static::deleted($fresh);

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
    public static function website(?string $kind = null)
    {
        return static::query()->onWebsite($kind)->get()->map->websiteCard()->values();
    }

    public function scopeOnWebsite($q, ?string $kind = null)
    {
        return $q->with(['designation:id,name', 'subject:id,name'])->where('show_on_website', true)->where('status', 'active')
            ->when($kind, fn ($w) => $w->where('kind', $kind))
            ->orderBy('website_order')->orderBy('name_en')->orderBy('id');
    }

    /** what the school chose to show for everyone of a kind, or null while it has not chosen */
    public static function websiteFieldsFor(string $kind): ?array
    {
        $saved = Cache::rememberForever("people.website_fields.{$kind}", fn () => DB::table('website_people_fields')->where('kind', $kind)->value('fields') ?? '');

        return $saved === '' ? null : json_decode($saved, true);
    }

    public static function setWebsiteFields(string $kind, array $fields): void
    {
        DB::table('website_people_fields')->updateOrInsert(['kind' => $kind], ['fields' => json_encode(array_values($fields))]);
        foreach (["people.website_fields.{$kind}", 'home.teachers.v3', 'about.teachers.v5'] as $key) {
            Cache::forget($key);
        }
    }

    /** the private details the website shows: the school's one choice, and until it is made what the record said before */
    public function published(): array
    {
        return static::websiteFieldsFor($this->kind) ?? $this->website_fields ?? ($this->website_contact ? ['phone', 'email'] : []);
    }
    public function websiteCard(): array
    {
        $open = $this->published();
        $years = $this->joining_date ? (int) now()->year - (int) $this->joining_date->format('Y') : 0;
        $phone = in_array('phone', $open, true);

        return ['id' => $this->id, 'name' => $this->name_en, 'photo' => $this->photo, 'designation' => $this->designation?->name, 'department' => $this->subject?->name,
            'qualification' => collect($this->education)->pluck('degree')->filter()->implode(', ') ?: null,
            'experience' => $this->experience ?: ($years > 0 ? "{$years} years" : null),
            'bio' => $this->bio, 'phone' => $phone ? $this->phone : null, 'whatsapp' => $phone ? $this->whatsapp : null,
            'email' => in_array('email', $open, true) ? $this->email : null, 'order' => $this->website_order];
    }

    /** everything the person's own page on the website shows */
    public function websiteProfile(): array
    {
        $open = $this->published();
        $private = [];
        foreach (array_diff(self::WEBSITE_FIELDS, ['phone', 'email']) as $key) {
            $value = in_array($key, $open, true) ? $this->{$key} : null;
            $private[$key] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }

        return $this->websiteCard() + $private + ['joining_date' => $this->joining_date?->toDateString(),
            'education' => collect($this->education)->map(fn ($e) => collect($e)->only(['degree', 'institution', 'board', 'year', 'result'])->all())->values()->all()];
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
