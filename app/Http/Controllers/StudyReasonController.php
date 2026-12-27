<?php

namespace App\Http\Controllers;

use App\Models\StudyReason;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** The screen where the office writes the "Why Study Here" points of the home page. */
class StudyReasonController extends Controller
{
    public function show()
    {
        return Inertia::render('PublicWhyStudy', ['reasons' => StudyReason::forHome()]);
    }

    public function edit()
    {
        return Inertia::render('WebsiteManagement/StudyReasons', [
            'items' => StudyReason::query()->orderBy('position')->orderBy('id')->pluck('text')->all(),
            'max' => StudyReason::MAX,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'items' => ['present', 'array', 'max:'.StudyReason::MAX],
            'items.*' => ['required', 'string', 'max:200'],
        ], ['items.*.required' => 'A point cannot be empty: write it or remove it.']);

        $lines = array_values(array_filter(array_map('trim', $data['items']), fn ($l) => $l !== ''));

        DB::transaction(function () use ($lines) {
            StudyReason::query()->delete();
            foreach ($lines as $i => $text) {
                StudyReason::create(['text' => $text, 'position' => $i]);
            }
        });
        StudyReason::forgetHome();

        return back()->with('success', 'The "Why Study Here" points were saved.');
    }
}
