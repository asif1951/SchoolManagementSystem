<?php

namespace App\Http\Controllers;

use App\Models\Library\Book;
use App\Models\Library\Term;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

/** The Library page of the public website: only the books the school switched on for the website, with no prices or stock figures. */
class PublicLibraryController extends Controller
{
    public const CACHE_KEY = 'public.library.filters';

    public function index(Request $request)
    {
        $search = trim(mb_substr((string) $request->input('search', ''), 0, 100));
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $category = (int) $request->input('category') ?: '';
        $class = mb_substr((string) $request->input('class', ''), 0, 60);

        $query = Book::query()->where('is_public', true)->where('is_active', true)
            ->addSelect('lib_books.*')
            ->addSelect(['school_qty' => \App\Models\Library\Stock::select('qty')->whereColumn('book_id', 'lib_books.id')->where('scope', 'school')->limit(1)])
            ->with(['category:id,name', 'type:id,name', 'subject:id,name'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('author', 'like', $like)->orWhere('publisher', 'like', $like)->orWhere('isbn', 'like', $like)))
            ->when($category, fn ($q, $v) => $q->where('category_id', $v))
            ->when($class !== '', fn ($q) => $q->where('class_name', $class))
            ->orderBy('title')->orderBy('id');

        // the two pick-lists change rarely: kept for a minute (and cleared when a book is saved)
        $options = Cache::remember(self::CACHE_KEY, 60, function () {
            $books = Book::query()->where('is_public', true)->where('is_active', true);

            return [
                'categories' => Term::whereIn('id', (clone $books)->whereNotNull('category_id')->distinct()->pluck('category_id'))->orderBy('name')->get(['id', 'name'])->toArray(),
                'classes'    => \App\Models\SchoolClass::sortNames((clone $books)->whereNotNull('class_name')->where('class_name', '!=', '')->distinct()->pluck('class_name'))->all(),
            ];
        });

        return Inertia::render('PublicLibrary', [
            'filters'    => ['search' => $search, 'category' => $category, 'class' => $class],
            'categories' => $options['categories'],
            'classes'    => array_values($options['classes']),
            'rows'       => Lists::page($query, 12)->through(fn (Book $b) => [
                'id' => $b->id, 'title' => $b->title, 'author' => $b->author, 'publisher' => $b->publisher, 'edition' => $b->edition,
                'category' => $b->category?->name, 'type' => $b->type?->name, 'class' => $b->class_name, 'subject' => $b->subject?->name,
                // only the school's own books can say whether they are on the shelf
                'available' => $b->in_school ? ((int) $b->school_qty > 0) : null,
            ]),
        ]);
    }
}
