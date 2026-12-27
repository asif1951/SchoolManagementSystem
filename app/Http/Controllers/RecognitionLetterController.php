<?php

namespace App\Http\Controllers;

use App\Models\RecognitionLetter;
use App\Services\Translator;
use App\Support\Lists;
use App\Support\Picture;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Information → Teaching Permission & Recognition Letter, and its screen under Website Management. */
class RecognitionLetterController extends Controller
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
                ->orWhere('memo_no', 'like', $like)->orWhereIn('title', $also)))
            ->orderByDesc('issued_on')->orderByDesc('id');
    }

    /** the public page */
    public function show(Request $request)
    {
        $search = $this->search($request);
        $page = Lists::page($this->matching(RecognitionLetter::where('published', true), $search, Translator::sourcesLike($search)), 9);
        $page->through(fn (RecognitionLetter $letter) => [
            'id' => $letter->id, 'title' => $letter->title, 'authority' => $letter->authority, 'memo_no' => $letter->memo_no,
            'issued_on' => $letter->issued_on?->format('d M Y'), 'file' => $letter->file,
        ]);

        return Inertia::render('PublicRecognition', ['filters' => ['search' => $search], 'rows' => $page]);
    }

    public function index(Request $request)
    {
        $f = [
            'search' => $this->search($request),
            'status' => in_array($request->input('status'), ['live', 'draft'], true) ? $request->input('status') : '',
        ];

        return Inertia::render('WebsiteManagement/RecognitionLetters', [
            'filters' => $f,
            'rows' => Lists::page($this->matching(RecognitionLetter::query()
                ->when($f['status'] !== '', fn ($q) => $q->where('published', $f['status'] === 'live')), $f['search']), 12),
        ]);
    }

    private function save(Request $request, RecognitionLetter $letter): void
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'authority' => ['nullable', 'string', 'max:255'],
            'memo_no' => ['nullable', 'string', 'max:120'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
            'published' => ['required', 'boolean'],
            'attachment' => [$letter->exists ? 'nullable' : 'required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:25600'],
        ], [
            'title.required' => 'Write the name of the letter.', 'attachment.required' => 'Choose the letter as a PDF or a picture.',
            'attachment.mimes' => 'The letter must be a PDF or a picture.', 'attachment.max' => 'The letter may be at most 25 MB.',
        ]);

        $had = $letter->file;
        unset($d['attachment']);
        $letter->fill($d);

        if ($request->hasFile('attachment')) {
            $letter->file = Picture::store($request->file('attachment'), 'website/recognition');
        }

        $letter->save();

        if ($had && $had !== $letter->file) {
            Picture::delete($had);
        }
    }

    public function store(Request $request)
    {
        $this->save($request, new RecognitionLetter);

        return back()->with('success', 'The letter was added.');
    }

    public function update(Request $request, int $letter)
    {
        $this->save($request, RecognitionLetter::findOrFail($letter));

        return back()->with('success', 'The letter was saved.');
    }

    public function destroy(int $letter)
    {
        $letter = RecognitionLetter::findOrFail($letter);
        $letter->delete();
        Picture::delete($letter->file);

        return back()->with('success', 'The letter was deleted.');
    }
}
