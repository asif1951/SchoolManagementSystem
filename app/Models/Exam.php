<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One exam of an academic year (1st terminal, half-yearly, annual …). */
class Exam extends Model
{
    public const STATUSES = ['draft', 'open', 'closed'];

    protected $fillable = ['academic_year', 'name', 'weight', 'sort_order', 'status', 'starts_on', 'ends_on', 'is_final', 'instructions', 'shares', 'is_class_test'];

    protected $casts = [
        'weight'     => 'decimal:2',
        'sort_order' => 'integer',
        'is_final'   => 'boolean',
        'starts_on'  => 'date',
        'ends_on'    => 'date',
        'shares'     => 'array',
        'is_class_test' => 'boolean',
    ];

    protected static function booted(): void
    {
        // an exam's dates are shown, and may be changed, in the Academic Calendar: keep its event in step
        static::saved(function (Exam $exam) {
            $event = CalendarEvent::where('exam_id', $exam->id)->first();

            if (! $exam->starts_on) {
                $event?->delete();

                return;
            }

            $data = ['type' => 'exam', 'title' => mb_substr($exam->name, 0, 150), 'starts_on' => $exam->starts_on->toDateString(), 'ends_on' => ($exam->ends_on ?? $exam->starts_on)->toDateString()];
            $event ? $event->update($data) : CalendarEvent::create($data + ['exam_id' => $exam->id]);
        });

        static::deleting(fn (Exam $exam) => CalendarEvent::where('exam_id', $exam->id)->first()?->delete());
    }

    /**
     * Something this exam's result is worked from has changed: processed results of this exam, and of the exams that
     * add its marks to theirs, are out of date.
     */
    public static function markStale(Exam $exam, ?array $classIds = null): void
    {
        $ids = static::forYear((string) $exam->academic_year)->whereNotNull('shares')->get(['id', 'shares'])
            ->filter(fn ($e) => collect($e->shares)->contains('exam', $exam->id))->pluck('id')->push($exam->id);

        \Illuminate\Support\Facades\DB::table('exam_classes')->whereIn('exam_id', $ids)->when($classIds !== null, fn ($q) => $q->whereIn('class_id', $classIds))
            ->whereNotNull('processed_at')->update(['stale' => true]);
    }

    public function papers()
    {
        return $this->hasMany(ExamPaper::class);
    }

    public function scopeForYear($q, string $year)
    {
        return $q->where('academic_year', $year);
    }

    public function scopeOrdered($q)
    {
        return $q->orderBy('sort_order')->orderBy('id');
    }

    /** Total weight of a year's exams (should be 100 before results are published). */
    public static function weightTotal(string $year): float
    {
        return (float) static::query()->forYear($year)->sum('weight');
    }
}
