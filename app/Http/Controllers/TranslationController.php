<?php

namespace App\Http\Controllers;

use App\Models\Translation;
use App\Services\Translator;
use App\Support\Lists;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Website Management → Bangla Translations: what the website shows in Bangla, and the office's corrections. */
class TranslationController extends Controller
{
    public function index(Request $request)
    {
        $f = [
            'search' => trim(mb_substr((string) $request->input('search', ''), 0, 100)),
            'status' => in_array($request->input('status'), ['auto', 'manual', 'waiting'], true) ? $request->input('status') : '',
        ];
        $like = '%' . addcslashes($f['search'], '%_\\') . '%';

        $query = Translation::query()
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('source', 'like', $like)->orWhere('bn', 'like', $like)))
            ->when($f['status'] === 'auto', fn ($q) => $q->where('manual', false)->whereNotNull('bn'))
            ->when($f['status'] === 'manual', fn ($q) => $q->where('manual', true))
            ->when($f['status'] === 'waiting', fn ($q) => $q->whereNull('bn'))
            ->orderByDesc('id');

        return Inertia::render('WebsiteManagement/Translations', [
            'filters' => $f,
            'rows' => Lists::page($query, 20)->through(fn (Translation $t) => ['id' => $t->id, 'source' => $t->source, 'bn' => $t->bn, 'manual' => $t->manual]),
            'waiting' => Translation::query()->whereNull('bn')->count(),
            'problem' => \Illuminate\Support\Facades\Cache::get('translations.problem'),
        ]);
    }

    public function update(Request $request, Translation $translation)
    {
        $d = $request->validate(['bn' => ['required', 'string', 'max:10000']], ['bn.required' => 'Write the Bangla.']);
        // one line stays one line: a line break would split the writing it belongs to
        $translation->update(['bn' => trim(preg_replace('/\s*[\r\n]+\s*/u', ' ', $d['bn'])), 'manual' => true]);

        return back()->with('success', 'The Bangla was saved.');
    }

    /** what still has no Bangla, for the browser of the office to translate when the server itself cannot reach Google */
    public function pending()
    {
        return response()->json(Translation::query()->whereNull('bn')->orderBy('tries')->orderBy('id')->limit(30)->get(['id', 'source']));
    }

    /** the Bangla the browser got from Google; kept only for lines still empty, so the office's own words are never replaced */
    public function fill(Request $request)
    {
        $items = $request->validate([
            'items' => ['required', 'array', 'max:60'],
            'items.*.id' => ['required', 'integer'],
            'items.*.bn' => ['required', 'string', 'max:5000'],
        ])['items'];

        $saved = 0;
        foreach ($items as $item) {
            $bn = trim(preg_replace('/\s*[\r\n]+\s*/u', ' ', $item['bn']));
            $saved += $bn === '' ? 0 : Translation::query()->whereKey($item['id'])->whereNull('bn')->update(['bn' => $bn, 'manual' => false, 'updated_at' => now()]);
        }
        \Illuminate\Support\Facades\Cache::forget('translations.problem');

        return response()->json(['saved' => $saved, 'left' => Translation::query()->whereNull('bn')->count()]);
    }

    /** back to the machine's translation */
    public function reset(Translation $translation)
    {
        $translation->update(['bn' => null, 'manual' => false, 'tries' => 0, 'tried_at' => null]);
        Translator::fill(20);

        return back()->with('success', 'Translated again automatically.');
    }

    /** everything the website has written, and whatever is still waiting */
    public function run()
    {
        $done = \App\Services\TranslateSite::run(60);
        $left = Translation::query()->whereNull('bn')->count();

        if ($done === 0 && $left > 0) {
            return back()->with('error', 'Google Translate did not answer from this server' . (Translator::$problem ? ' (' . Translator::$problem . ')' : '') . ". {$left} line(s) are waiting; they are tried again by themselves.");
        }

        return back()->with('success', $done ? "{$done} line(s) translated" . ($left ? ", {$left} still waiting." : '.') : 'Everything is translated.');
    }
}
