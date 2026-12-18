<?php

namespace App\Http\Controllers\Library;

use App\Models\Library\Book;
use App\Models\Library\Distribution;
use App\Models\Library\Movement;
use App\Models\Library\Payment;
use App\Models\Library\TradeItem;
use App\Models\Library\Term;
use App\Models\SchoolClass;
use App\Models\StudyGroup;
use App\Models\Subject;
use App\Support\Lists;
use App\Http\Controllers\PublicLibraryController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** The book catalogue and the words the library is set up with (categories, types, heads, payment methods). */
class CatalogController extends LibraryController
{
    private const QTY = '(select coalesce(qty, 0) from lib_stocks s where s.book_id = lib_books.id and s.scope = ?)';

    public function books(Request $request, string $scope)
    {
        $scope = $this->scoped($scope);
        $this->allow($request, $scope);

        $search = trim((string) $request->input('search'));
        $f = [
            'search'   => $search,
            'category' => (int) $request->input('category') ?: '',
            'type'     => (int) $request->input('type') ?: '',
            'class'    => (string) $request->input('class'),
            'stock'    => in_array($request->input('stock'), ['low', 'out', 'in'], true) ? (string) $request->input('stock') : '',
            'status'   => in_array($request->input('status'), ['active', 'inactive'], true) ? (string) $request->input('status') : '',
            'sort'     => in_array($request->input('sort'), ['title', 'stock', 'price'], true) ? (string) $request->input('sort') : 'title',
            'dir'      => $request->input('dir') === 'desc' ? 'desc' : 'asc',
        ];

        $query = Book::query()->withStock($scope)->with(['category:id,name', 'type:id,name', 'subject:id,name'])
            ->where($scope === 'school' ? 'in_school' : 'in_business', true)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', "%{$search}%")->orWhere('code', 'like', "{$search}%")->orWhere('isbn', 'like', "{$search}%")->orWhere('author', 'like', "%{$search}%")))
            ->when($f['category'], fn ($q, $v) => $q->where('category_id', $v))
            ->when($f['type'], fn ($q, $v) => $q->where('type_id', $v))
            ->when($f['class'] !== '', fn ($q) => $q->where('class_name', $f['class']))
            ->when($f['status'] !== '', fn ($q) => $q->where('is_active', $f['status'] === 'active'))
            ->when($f['stock'] === 'low', fn ($q) => $q->whereRaw(self::QTY . ' <= lib_books.low_stock', [$scope]))
            ->when($f['stock'] === 'out', fn ($q) => $q->whereRaw(self::QTY . ' = 0', [$scope]))
            ->when($f['stock'] === 'in', fn ($q) => $q->whereRaw(self::QTY . ' > 0', [$scope]));

        match ($f['sort']) {
            'stock' => $query->orderByRaw(self::QTY . " {$f['dir']}", [$scope]),
            'price' => $query->orderBy('sale_price', $f['dir']),
            default => $query->orderBy('title', $f['dir']),
        };

        return Inertia::render('Library/Books', [
            'scope'      => $scope,
            'books'      => Lists::page($query->orderBy('id'), 15)->through(fn (Book $b) => $b->only(['id', 'code', 'title', 'author', 'publisher', 'isbn', 'edition', 'category_id', 'type_id', 'class_name', 'subject_id', 'study_group_id', 'purchase_price', 'sale_price', 'low_stock', 'in_school', 'in_business', 'is_active', 'is_public']) + [
                'stock' => (int) $b->stock, 'category' => $b->category?->name, 'type' => $b->type?->name, 'subject' => $b->subject?->name,
            ]),
            'filters'    => $f,
            'categories' => Term::where(['kind' => 'category', 'is_active' => true])->orderBy('name')->get(['id', 'name']),
            'types'      => Term::where(['kind' => 'type', 'is_active' => true])->orderBy('name')->get(['id', 'name']),
            'classNames' => SchoolClass::sortNames(SchoolClass::query()->distinct()->pluck('class_name')),
            'subjects'   => Subject::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'groups'     => StudyGroup::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'can'        => $this->can($request, $scope),
        ]);
    }

    public function storeBook(Request $request, string $scope)
    {
        $this->setup($request);
        $d = $this->bookData($request, null);
        $d[$this->scoped($scope) === 'school' ? 'in_school' : 'in_business'] = true;
        $auto = empty($d['code']);
        $d['code'] = $d['code'] ?: 'T' . uniqid();

        $book = Book::create($d);
        Cache::forget(PublicLibraryController::CACHE_KEY);
        if ($auto) {
            $book->update(['code' => sprintf('BK-%05d', $book->id)]);
        }

        return back()->with('success', "\"{$book->title}\" added.");
    }

    public function updateBook(Request $request, string $scope, Book $book)
    {
        $this->setup($request);
        $book->update($this->bookData($request, $book));
        Cache::forget(PublicLibraryController::CACHE_KEY);

        return back()->with('success', "\"{$book->title}\" saved.");
    }

    /** one click: show the book on the public website's Library page, or take it off */
    public function togglePublic(Request $request, string $scope, Book $book)
    {
        $this->setup($request);
        $book->update(['is_public' => ! $book->is_public]);
        Cache::forget(PublicLibraryController::CACHE_KEY);

        return back()->with('success', "\"{$book->title}\" is " . ($book->is_public ? 'now on the website.' : 'no longer on the website.'));
    }

    public function destroyBook(Request $request, string $scope, Book $book)
    {
        $this->setup($request);

        if (Movement::where('book_id', $book->id)->exists() || TradeItem::where('book_id', $book->id)->exists() || Distribution::where('book_id', $book->id)->exists()) {
            return back()->with('error', "\"{$book->title}\" has stock or sales records, so it cannot be deleted. Switch it off instead.");
        }
        $book->delete();
        Cache::forget(PublicLibraryController::CACHE_KEY);

        return back()->with('success', "\"{$book->title}\" deleted.");
    }

    /** a few books matching what is typed, for the pickers of the forms */
    public function search(Request $request)
    {
        $d = $request->validate(['scope' => ['required', 'in:school,business'], 'q' => ['nullable', 'string', 'max:80']]);
        abort_unless($request->user()->canDo("library.{$d['scope']}.manage") || $request->user()->canDo("library.{$d['scope']}.view"), 403);
        $q = trim((string) ($d['q'] ?? ''));

        return Book::query()->withStock($d['scope'])->where('is_active', true)->where($d['scope'] === 'school' ? 'in_school' : 'in_business', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', "%{$q}%")->orWhere('code', 'like', "{$q}%")->orWhere('isbn', 'like', "{$q}%")))
            ->orderBy('title')->limit(15)->get()
            ->map(fn (Book $b) => ['id' => $b->id, 'label' => $b->title, 'sub' => trim($b->code . ' · ' . ($b->class_name ?: '')), 'stock' => (int) $b->stock, 'purchase_price' => $b->purchase_price, 'sale_price' => $b->sale_price]);
    }

    private function bookData(Request $request, ?Book $book): array
    {
        return $request->validate([
            'code'           => ['nullable', 'string', 'max:20', Rule::unique('lib_books', 'code')->ignore($book?->id)],
            'title'          => ['required', 'string', 'max:200'],
            'author'         => ['nullable', 'string', 'max:150'],
            'publisher'      => ['nullable', 'string', 'max:150'],
            'isbn'           => ['nullable', 'string', 'max:30'],
            'edition'        => ['nullable', 'string', 'max:30'],
            'category_id'    => ['nullable', Rule::exists('lib_terms', 'id')->where('kind', 'category')],
            'type_id'        => ['nullable', Rule::exists('lib_terms', 'id')->where('kind', 'type')],
            'class_name'     => ['nullable', 'string', 'max:60'],
            'subject_id'     => ['nullable', 'exists:subjects,id'],
            'study_group_id' => ['nullable', 'exists:study_groups,id'],
            'purchase_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'sale_price'     => ['required', 'numeric', 'min:0', 'max:9999999'],
            'low_stock'      => ['required', 'integer', 'min:0', 'max:100000'],
            'in_school'      => ['required', 'boolean'],
            'in_business'    => ['required', 'boolean'],
            'is_active'      => ['required', 'boolean'],
            'is_public'      => ['sometimes', 'boolean'],
        ]);
    }

    /* ---------- categories, types, heads, methods ---------- */

    public function terms(Request $request)
    {
        abort_unless($request->user()->canDo('library.setup') || $request->user()->canDo('library.school.view') || $request->user()->canDo('library.business.view'), 403);

        $kind = array_key_exists((string) $request->input('kind'), Term::KINDS) ? (string) $request->input('kind') : 'category';
        $search = trim((string) $request->input('search'));
        $query = Term::query()->where('kind', $kind)->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))->orderBy('name');

        $useCount = fn (Term $t) => match ($t->kind) {
            'category' => Book::where('category_id', $t->id)->count(),
            'type'     => Book::where('type_id', $t->id)->count(),
            'method'   => Payment::where('method_id', $t->id)->count(),
            default    => Payment::where('term_id', $t->id)->count(),
        };

        return Inertia::render('Library/Terms', [
            'kind'    => $kind,
            'kinds'   => Term::KINDS,
            'terms'   => Lists::page($query, 15)->through(fn (Term $t) => ['id' => $t->id, 'name' => $t->name, 'is_active' => $t->is_active, 'used' => $useCount($t)]),
            'filters' => ['kind' => $kind, 'search' => $search],
            'can'     => ['setup' => $request->user()->canDo('library.setup')],
        ]);
    }

    public function storeTerm(Request $request)
    {
        $this->setup($request);
        $d = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Term::KINDS))],
            'name' => ['required', 'string', 'max:100', Rule::unique('lib_terms', 'name')->where('kind', $request->input('kind'))],
        ], ['name.unique' => 'This name is already in the list.']);

        Term::create($d + ['is_active' => true]);

        return back()->with('success', "\"{$d['name']}\" added.");
    }

    public function updateTerm(Request $request, Term $term)
    {
        $this->setup($request);
        $d = $request->validate([
            'name'      => ['required', 'string', 'max:100', Rule::unique('lib_terms', 'name')->where('kind', $term->kind)->ignore($term->id)],
            'is_active' => ['required', 'boolean'],
        ], ['name.unique' => 'This name is already in the list.']);
        $term->update($d);

        return back()->with('success', "\"{$term->name}\" saved.");
    }

    public function destroyTerm(Request $request, Term $term)
    {
        $this->setup($request);
        $used = match ($term->kind) {
            'category' => Book::where('category_id', $term->id)->exists(),
            'type'     => Book::where('type_id', $term->id)->exists(),
            'method'   => Payment::where('method_id', $term->id)->exists(),
            default    => Payment::where('term_id', $term->id)->exists(),
        };
        if ($used) {
            return back()->with('error', "\"{$term->name}\" is in use, so it cannot be deleted. Switch it off instead.");
        }
        $term->delete();

        return back()->with('success', "\"{$term->name}\" deleted.");
    }
}
