<?php

namespace App\Http\Controllers;

use App\Models\WebsiteDocument;
use App\Services\Translator;
use App\Support\Lists;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The pages of the website's Information menu, and their screen under Website Management. */
class WebsiteDocumentController extends Controller
{
    private function search(Request $request): string
    {
        return trim(mb_substr((string) $request->input('search', ''), 0, 100));
    }

    private function matching($query, string $search, array $also = [])
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';

        return $query
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('authority', 'like', $like)
                ->orWhere('memo_no', 'like', $like)->orWhere('body', 'like', $like)->orWhereIn('title', $also)))
            ->orderByDesc('issued_on')->orderByDesc('id');
    }

    /** a public page */
    public function show(Request $request, string $kind)
    {
        $search = $this->search($request);
        $page = Lists::page($this->matching(WebsiteDocument::where('kind', $kind)->where('published', true), $search, Translator::sourcesLike($search)), 9);
        $page->through(fn (WebsiteDocument $letter) => [
            'id' => $letter->id, 'title' => $letter->title, 'body' => $letter->body, 'authority' => $letter->authority, 'memo_no' => $letter->memo_no,
            'issued_on' => $letter->issued_on?->format('d M Y'), 'file' => $letter->file,
        ]);

        return Inertia::render('PublicDocuments', ['kind' => $kind, 'heading' => WebsiteDocument::KINDS[$kind], 'filters' => ['search' => $search], 'rows' => $page]);
    }

    public function index(Request $request, string $kind)
    {
        $f = [
            'search' => $this->search($request),
            'status' => in_array($request->input('status'), ['live', 'draft'], true) ? $request->input('status') : '',
        ];

        return Inertia::render('WebsiteManagement/Documents', [
            'kind' => $kind,
            'group' => isset(WebsiteDocument::ADMISSION[$kind]) ? 'admission' : 'information',
            'kinds' => isset(WebsiteDocument::ADMISSION[$kind]) ? WebsiteDocument::ADMISSION : WebsiteDocument::INFORMATION,
            'filters' => $f,
            'rows' => Lists::page($this->matching(WebsiteDocument::where('kind', $kind)
                ->when($f['status'] !== '', fn ($q) => $q->where('published', $f['status'] === 'live')), $f['search']), 12),
        ]);
    }

    private function save(Request $request, WebsiteDocument $letter): void
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:20000'],
            'remove_file' => ['nullable', 'boolean'],
            'authority' => ['nullable', 'string', 'max:255'],
            'memo_no' => ['nullable', 'string', 'max:120'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
            'published' => ['required', 'boolean'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:25600'],
        ], [
            'title.required' => 'Write the name of the document.', 
            'attachment.mimes' => 'The document must be a PDF or a picture.', 'attachment.max' => 'The document may be at most 25 MB.',
        ]);

        $had = $letter->file;
        $remove = (bool) ($d['remove_file'] ?? false);
        unset($d['attachment'], $d['remove_file']);
        $letter->fill($d);

        if (! $request->hasFile('attachment') && ($remove || ! $had) && blank($d['body'] ?? null)) {
            throw ValidationException::withMessages(['attachment' => 'Write the text, or choose a PDF or a picture.']);
        }

        if ($remove) {
            $letter->file = null;
        }

        if ($request->hasFile('attachment')) {
            $letter->file = Picture::store($request->file('attachment'), 'website/documents');
        }

        $letter->save();

        if ($had && $had !== $letter->file) {
            Picture::delete($had);
        }
    }

    public function store(Request $request, string $kind)
    {
        $this->save($request, new WebsiteDocument(['kind' => $kind]));

        return back()->with('success', 'The document was added.');
    }

    public function update(Request $request, string $kind, int $letter)
    {
        $this->save($request, WebsiteDocument::where('kind', $kind)->findOrFail($letter));

        return back()->with('success', 'The document was saved.');
    }

    public function destroy(string $kind, int $letter)
    {
        $letter = WebsiteDocument::where('kind', $kind)->findOrFail($letter);
        $letter->delete();
        Picture::delete($letter->file);

        return back()->with('success', 'The document was deleted.');
    }
}
