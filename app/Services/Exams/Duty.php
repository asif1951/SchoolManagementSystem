<?php

namespace App\Services\Exams;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\Hr\Employee;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Exam duty: the teachers who watch each room on each exam day.
 * A room's hours on a day come from the papers of the classes seated in it. One teacher cannot be in two rooms whose hours
 * overlap (hours that are not known count as overlapping), whatever exam the other duty belongs to.
 */
class Duty
{
    /** the days of the exam on which some class has a paper, with the classes that sit that day */
    public function days(Exam $exam): Collection
    {
        return DB::table('exam_schedules')->where('exam_id', $exam->id)->selectRaw('date, class_id')->distinct()->orderBy('date')->get()
            ->groupBy(fn ($r) => substr((string) $r->date, 0, 10))->map(fn ($g) => $g->pluck('class_id')->map(fn ($i) => (int) $i)->all());
    }

    /**
     * The rooms of one day with what sits there: [room id => ['classes' => [class id => students], 'from' => ?, 'to' => ?]].
     * Rooms where nobody is seated for that day are left out (they can still be given a duty by hand).
     */
    public function rooms(int $examId, string $date): array
    {
        $papers = DB::table('exam_schedules')->where('exam_id', $examId)->whereDate('date', $date)->get(['class_id', 'starts_at', 'ends_at'])->groupBy('class_id');

        if ($papers->isEmpty()) {
            return [];
        }

        $out = [];

        foreach (DB::table('exam_seats')->where('exam_id', $examId)->whereIn('class_id', $papers->keys())->groupBy('room_id', 'class_id')->selectRaw('room_id, class_id, COUNT(*) n')->get() as $s) {
            $out[$s->room_id]['classes'][(int) $s->class_id] = (int) $s->n;
        }

        foreach ($out as $roomId => &$room) {
            $rows = $papers->only(array_keys($room['classes']))->flatten(1);
            $known = $rows->every(fn ($r) => $r->starts_at && $r->ends_at);
            $room['from'] = $known ? $rows->min('starts_at') : null;
            $room['to'] = $known ? $rows->max('ends_at') : null;
        }

        unset($room);

        return $out;
    }

    /** do two rooms' hours meet? Unknown hours meet everything. */
    public function overlap(?string $from1, ?string $to1, ?string $from2, ?string $to2): bool
    {
        return ! ($from1 && $to1 && $from2 && $to2) || ($from1 < $to2 && $from2 < $to1);
    }

    /** [from, to] of a room on a day of an exam, as the papers say (nulls when not known) */
    public function window(int $examId, int $roomId, string $date): array
    {
        $room = $this->rooms($examId, $date)[$roomId] ?? null;

        return [$room['from'] ?? null, $room['to'] ?? null];
    }

    /**
     * Every duty on a day, in any exam, with the hours of its room: used to find who is busy while a room is being watched.
     *
     * @return Collection<int,object{id:int,exam_id:int,room_id:int,teacher_id:int,from:?string,to:?string}>
     */
    public function onDay(string $date): Collection
    {
        $duties = DB::table('exam_invigilators')->whereDate('date', $date)->get(['id', 'exam_id', 'room_id', 'teacher_id']);
        $windows = [];

        foreach ($duties->pluck('exam_id')->unique() as $examId) {
            $windows[$examId] = $this->rooms($examId, $date);
        }

        return $duties->each(function ($d) use ($windows) {
            foreach (["id", "exam_id", "room_id", "teacher_id"] as $k) {
                $d->$k = (int) $d->$k;
            }

            $d->from = $windows[$d->exam_id][$d->room_id]['from'] ?? null;
            $d->to = $windows[$d->exam_id][$d->room_id]['to'] ?? null;
        });
    }

    /** teacher id => the name of the room he or she is in at the same time as this room (for the choice list) */
    public function busy(Collection $onDay, int $roomId, ?string $from, ?string $to, Collection $roomNames): array
    {
        $busy = [];

        foreach ($onDay as $d) {
            if ($d->room_id !== $roomId && $this->overlap($from, $to, $d->from, $d->to)) {
                $busy[$d->teacher_id] = $roomNames[$d->room_id] ?? 'another room';
            }
        }

        return $busy;
    }

    public function add(Exam $exam, string $date, int $roomId, int $teacherId, User $by): string
    {
        $teacher = Employee::teachers()->whereKey($teacherId)->first(['id', 'name_en']) ?? $this->fail('This person is not a current teacher.');
        $room = DB::table('exam_rooms')->where('id', $roomId)->first(['id', 'name']) ?? $this->fail('This room does not exist.');
        $days = $this->days($exam);
        $days->has($date) || $this->fail('No paper of this exam is on that day.');

        [$from, $to] = $this->window($exam->id, $roomId, $date);

        foreach ($this->onDay($date) as $d) {
            if ($d->teacher_id === $teacherId && $d->room_id !== $roomId && $this->overlap($from, $to, $d->from, $d->to)) {
                $other = DB::table('exam_rooms')->where('id', $d->room_id)->value('name');
                $this->fail("{$teacher->name_en} is already on duty in {$other} at the same time. A teacher cannot watch two rooms together.");
            }
        }

        $id = DB::table('exam_invigilators')->insertOrIgnore(['exam_id' => $exam->id, 'room_id' => $roomId, 'teacher_id' => $teacherId, 'date' => $date, 'created_at' => now(), 'updated_at' => now()]);
        $id && AuditLog::record($exam, 'exam.duty.added', ['room' => $room->name, 'teacher' => $teacher->name_en, 'date' => $date], $by->id);

        return "{$teacher->name_en} will watch {$room->name}.";
    }

    public function remove(Exam $exam, int $dutyId, User $by): string
    {
        $duty = DB::table('exam_invigilators')->where('id', $dutyId)->where('exam_id', $exam->id)->first() ?? abort(404);
        $name = DB::table('employees')->where('id', $duty->teacher_id)->value('name_en');
        DB::table('exam_invigilators')->where('id', $dutyId)->delete();
        AuditLog::record($exam, 'exam.duty.removed', ['room_id' => $duty->room_id, 'teacher_id' => $duty->teacher_id, 'date' => substr((string) $duty->date, 0, 10)], $by->id);

        return $name . ' was taken off the room.';
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['teacher' => $message]);
    }
}
