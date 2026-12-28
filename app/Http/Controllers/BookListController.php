<?php

namespace App\Http\Controllers;

use App\Models\BookListItem;
use App\Models\SchoolClass;
use App\Services\Translator;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** The website's Book List page, and its screen under Website Management. */
class BookListController extends Controller
{
    /** how many books can be added in one go */
    private const MAX_ROWS = 30;

    /** the most books one PDF of the public page holds */
    private const MAX_PRINT = 1000;

    private function text(Request $request, string $key, int $max = 100): string
    {
        return trim(mb_substr((string) $request->input($key, ''), 0, $max));
    }

    private function matching($query, string $search, array $also = [])
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';

        return $query
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('subject', 'like', $like)
                ->orWhere('author', 'like', $like)->orWhere('publisher', 'like', $like)->orWhereIn('title', $also)->orWhereIn('subject', $also)))
            ->orderByDesc('academic_year')->orderByClass('class_name')->orderBy('id');
    }

    /** the public page */
    public function show(Request $request)
    {
        $live = fn () => BookListItem::where('published', true);
        $years = $live()->distinct()->orderByDesc('academic_year')->pluck('academic_year')->all();
        $now = (string) now('Asia/Dhaka')->year;
        $year = $this->text($request, 'year', 10);
        // the running session first; next year's list may be up already
        $year = in_array($year, $years, true) ? $year : (in_array($now, $years, true) ? $now : ($years[0] ?? ''));
        $classes = SchoolClass::sortNames($live()->where('academic_year', $year)->distinct()->pluck('class_name'))->all();
        $class = $this->text($request, 'class');
        $f = ['year' => $year, 'class' => in_array($class, $classes, true) ? $class : '', 'search' => $this->text($request, 'search')];
        $books = fn () => $this->matching($live()->where('academic_year', $year)->when($f['class'] !== '', fn ($q) => $q->where('class_name', $f['class'])),
            $f['search'], Translator::sourcesLike($f['search']));
        $row = fn (BookListItem $b) => ['id' => $b->id, 'class' => $b->class_name, 'title' => $b->title, 'subject' => $b->subject, 'author' => $b->author, 'publisher' => $b->publisher];

        return Inertia::render('PublicBookList', [
            'filters' => $f,
            'years' => $years,
            // 'key' goes back in the address; 'name' may be shown in Bangla
            'classes' => array_map(fn ($c) => ['key' => $c, 'name' => $c], $classes),
            'rows' => Lists::page($books(), 30)->through($row),
            // the whole list, read only when a visitor downloads or prints it
            'all' => Inertia::optional(fn () => $books()->limit(self::MAX_PRINT)->get()->map($row)),
        ]);
    }

    public function index(Request $request)
    {
        $f = [
            'search' => $this->text($request, 'search'),
            'year' => $this->text($request, 'year', 10),
            'class' => $this->text($request, 'class'),
            'status' => in_array($request->input('status'), ['live', 'draft'], true) ? $request->input('status') : '',
        ];
        $now = now('Asia/Dhaka')->year;

        return Inertia::render('WebsiteManagement/BookList', [
            'filters' => $f,
            'rows' => Lists::page($this->matching(BookListItem::query()
                ->when($f['year'] !== '', fn ($q) => $q->where('academic_year', $f['year']))
                ->when($f['class'] !== '', fn ($q) => $q->where('class_name', $f['class']))
                ->when($f['status'] !== '', fn ($q) => $q->where('published', $f['status'] === 'live')), $f['search']), 20),
            'classNames' => SchoolClass::sortNames(SchoolClass::distinct()->pluck('class_name')->merge(BookListItem::distinct()->pluck('class_name'))->unique())->all(),
            'years' => collect([$now + 1, $now])->map(fn ($y) => (string) $y)->merge(BookListItem::distinct()->pluck('academic_year'))->unique()->sortDesc()->values(),
            'thisYear' => (string) $now,
            'maxRows' => self::MAX_ROWS,
        ]);
    }

    private function shared(): array
    {
        return [
            'academic_year' => ['required', 'regex:/^\d{4}$/'],
            'class_name' => ['required', 'string', 'max:100'],
            'published' => ['required', 'boolean'],
        ];
    }

    private function book(string $prefix = ''): array
    {
        return [
            "{$prefix}title" => ['required', 'string', 'max:255'],
            "{$prefix}subject" => ['nullable', 'string', 'max:120'],
            "{$prefix}author" => ['nullable', 'string', 'max:255'],
            "{$prefix}publisher" => ['nullable', 'string', 'max:255'],
        ];
    }

    /** several books of one class at once */
    public function store(Request $request)
    {
        $d = $request->validate($this->shared() + ['books' => ['required', 'array', 'min:1', 'max:' . self::MAX_ROWS]] + $this->book('books.*.'), [
            'class_name.required' => 'Choose a class.', 'books.required' => 'Write at least one book.', 'books.*.title.required' => 'Write the name of every book.',
        ]);
        $shared = ['academic_year' => $d['academic_year'], 'class_name' => $d['class_name'], 'published' => $d['published']];

        DB::transaction(function () use ($d, $shared) {
            foreach ($d['books'] as $book) {
                BookListItem::create($shared + $book);
            }
        });
        $n = count($d['books']);

        return back()->with('success', $n === 1 ? 'The book was added.' : "{$n} books were added.");
    }

    public function update(Request $request, BookListItem $book)
    {
        $book->update($request->validate($this->shared() + $this->book(), ['class_name.required' => 'Choose a class.', 'title.required' => 'Write the name of the book.']));

        return back()->with('success', 'The book was saved.');
    }

    public function destroy(BookListItem $book)
    {
        $book->delete();

        return back()->with('success', 'The book was deleted.');
    }
}
