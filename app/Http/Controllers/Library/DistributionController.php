<?php

namespace App\Http\Controllers\Library;

use App\Models\Library\Book;
use App\Models\Library\Distribution;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\Library\Inventory;
use App\Services\Library\LibraryException;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Free books given to students, and taken back, damaged or lost. */
class DistributionController extends LibraryController
{
    public function index(Request $request)
    {
        $this->allow($request, 'school');

        $search = trim((string) $request->input('search'));
        [$from, $to] = $this->from($request);
        $f = [
            'search' => $search, 'from' => $from, 'to' => $to,
            'status' => array_key_exists((string) $request->input('status'), Distribution::STATUSES) ? (string) $request->input('status') : '',
            'class_id' => (int) $request->input('class_id') ?: '', 'session' => preg_match('/^\d{4}$/', (string) $request->input('session')) ? (string) $request->input('session') : '',
        ];

        $query = Distribution::query()->with(['book:id,title,code', 'student:id,student_name,student_id', 'schoolClass'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereHas('student', fn ($s) => $s->where('student_name', 'like', "%{$search}%")->orWhere('student_id', 'like', "{$search}%"))->orWhereHas('book', fn ($b) => $b->where('title', 'like', "%{$search}%")->orWhere('code', 'like', "{$search}%"))->orWhere('no', 'like', "{$search}%")))
            ->when($f['status'] !== '', fn ($q) => $q->where('status', $f['status']))
            ->when($f['class_id'], fn ($q, $v) => $q->where('class_id', $v))
            ->when($f['session'] !== '', fn ($q) => $q->where('session', $f['session']))
            ->when($from !== '', fn ($q) => $q->where('given_on', '>=', $from))
            ->when($to !== '', fn ($q) => $q->where('given_on', '<=', $to))
            ->orderByDesc('given_on')->orderByDesc('id');

        return Inertia::render('Library/Distributions', [
            'rows' => Lists::page($query, 15)->through(fn (Distribution $d) => [
                'id' => $d->id, 'no' => $d->no, 'book' => $d->book?->title, 'code' => $d->book?->code, 'student' => $d->student?->student_name, 'sid' => $d->student?->student_id,
                'class' => $d->schoolClass?->full_label, 'session' => $d->session, 'qty' => $d->qty, 'given_on' => $d->given_on->format('Y-m-d'), 'status' => $d->status, 'closed_on' => $d->closed_on?->format('Y-m-d'), 'note' => $d->note,
            ]),
            'filters' => $f, 'statuses' => Distribution::STATUSES, 'classes' => $this->classes(),
            'sessions' => SchoolClass::query()->distinct()->orderByDesc('academic_year')->pluck('academic_year'),
            'can' => $this->can($request, 'school'),
        ]);
    }

    /** the students of a class, and who already holds the chosen book this session */
    public function students(Request $request)
    {
        $this->allow($request, 'school', 'manage');
        $d = $request->validate(['class_id' => ['required', 'integer'], 'book_id' => ['required', 'integer'], 'q' => ['nullable', 'string', 'max:80']]);
        $class = SchoolClass::findOrFail($d['class_id']);
        $q = trim((string) ($d['q'] ?? ''));

        $students = Student::query()->where('class_id', $class->id)->where('status', 'active')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('student_name', 'like', "%{$q}%")->orWhere('student_id', 'like', "{$q}%")))
            ->orderByRaw('cast(roll_number as unsigned), student_name')->limit(300)->get(['id', 'student_name', 'student_id', 'roll_number']);

        $held = Distribution::where('book_id', $d['book_id'])->where('session', (string) $class->academic_year)->whereIn('status', ['issued', 'damaged', 'lost'])->whereIn('student_id', $students->pluck('id'))->pluck('status', 'student_id');

        return $students->map(fn ($s) => ['id' => $s->id, 'name' => $s->student_name, 'sid' => $s->student_id, 'roll' => $s->roll_number, 'held' => $held->get($s->id)])->values();
    }

    public function store(Request $request)
    {
        $this->allow($request, 'school', 'manage');
        $d = $request->validate([
            'class_id' => ['required', 'exists:classes,id'], 'book_id' => ['required', 'exists:lib_books,id'],
            'student_ids' => ['required', 'array', 'min:1', 'max:300'], 'student_ids.*' => ['integer', 'distinct'],
            'qty' => ['required', 'integer', 'min:1', 'max:20'], 'given_on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:200'],
        ], ['student_ids.required' => 'Tick at least one student.']);

        $class = SchoolClass::findOrFail($d['class_id']);
        $count = 0;

        $result = $this->attempt(function () use ($d, $class, &$count) {
            DB::transaction(function () use ($d, $class, &$count) {
                $students = Student::where('class_id', $class->id)->where('status', 'active')->whereIn('id', $d['student_ids'])->pluck('id');
                $held = Distribution::where('book_id', $d['book_id'])->where('session', (string) $class->academic_year)->whereIn('status', ['issued', 'damaged', 'lost'])->whereIn('student_id', $students)->pluck('student_id')->all();

                foreach ($students->diff($held) as $sid) {
                    $row = Distribution::create(['book_id' => $d['book_id'], 'student_id' => $sid, 'class_id' => $class->id, 'session' => (string) $class->academic_year, 'qty' => $d['qty'], 'given_on' => $d['given_on'], 'note' => $d['note'] ?? null, 'user_id' => auth()->id()]);
                    Inventory::number($row, 'DST');
                    Inventory::move((int) $d['book_id'], 'school', 'distribute', -(int) $d['qty'], $row->no);
                    $count++;
                }
                if ($count === 0) {
                    throw new LibraryException('Every chosen student already has this book for the session.');
                }
            });
        }, 'Books given.');

        return $count ? back()->with('success', "{$count} student(s) were given the book.") : $result;
    }

    /** the student brought it back, or it was damaged or lost */
    public function close(Request $request, Distribution $distribution)
    {
        $this->allow($request, 'school', 'manage');
        $d = $request->validate(['action' => ['required', 'in:returned,damaged,lost'], 'note' => ['nullable', 'string', 'max:200'], 'closed_on' => ['nullable', 'date', 'before_or_equal:today']]);

        return $this->attempt(function () use ($distribution, $d) {
            DB::transaction(function () use ($distribution, $d) {
                $row = Distribution::whereKey($distribution->id)->lockForUpdate()->first();
                if ($row->status !== 'issued') {
                    throw new LibraryException('This book was already dealt with.');
                }
                $row->update(['status' => $d['action'], 'closed_on' => $d['closed_on'] ?? now()->toDateString(), 'note' => $d['note'] ?? $row->note]);
                // a returned book is back on the shelf; a damaged or lost one is only written down
                Inventory::move($row->book_id, 'school', $d['action'] === 'returned' ? 'return' : $d['action'], $d['action'] === 'returned' ? $row->qty : 0, $row->no, $d['note'] ?? null);
            });
        }, 'Saved.');
    }

    /** a wrong entry: the book goes back to the stock and the record is removed */
    public function destroy(Request $request, Distribution $distribution)
    {
        $this->allow($request, 'school', 'manage');

        return $this->attempt(function () use ($distribution) {
            DB::transaction(function () use ($distribution) {
                $row = Distribution::whereKey($distribution->id)->lockForUpdate()->first();
                if ($row->status !== 'issued') {
                    throw new LibraryException('Only a book still with the student can be cancelled.');
                }
                Inventory::move($row->book_id, 'school', 'return', $row->qty, $row->no, 'Entry cancelled');
                $row->delete();
            });
        }, 'Entry cancelled; the book is back in the stock.');
    }

    private function classes(): array
    {
        return SchoolClass::query()->where('status', 'active')->get()
            ->sort(fn ($a, $b) => ((int) $b->academic_year <=> (int) $a->academic_year) ?: strnatcasecmp($a->class_name . ' ' . $a->section, $b->class_name . ' ' . $b->section))
            ->map(fn ($c) => ['id' => $c->id, 'label' => trim($c->full_label . ' · ' . $c->academic_year)])->values()->all();
    }
}
