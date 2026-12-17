<?php

namespace App\Http\Controllers;

use App\Models\WebsiteAbout;
use App\Support\Picture;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The "History" page: what the website shows, and the screen where the office writes it. */
class SchoolHistoryController extends Controller
{
    public function show()
    {
        return Inertia::render('PublicHistory', ['content' => $this->content()]);
    }

    public function edit()
    {
        return Inertia::render('WebsiteManagement/History', ['content' => $this->content()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'history' => ['nullable', 'string', 'max:20000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:25600'],
            'remove_photo' => ['boolean'],
        ]);

        $about = WebsiteAbout::current();
        $about->school_history = $data['history'] ?? null;
        $old = $about->history_image;
        if ($request->hasFile('photo')) {
            $about->history_image = Picture::store($request->file('photo'), 'website/about');
        } elseif ($request->boolean('remove_photo')) {
            $about->history_image = null;
        }
        $about->save();
        if ($old && $old !== $about->history_image) {
            Picture::delete($old);
        }

        return back()->with('success', 'History saved.');
    }

    private function content(): array
    {
        // reading the page never writes a row
        $about = WebsiteAbout::query()->orderBy('id')->first();

        return ['history' => $about?->school_history, 'photo' => $about?->history_image];
    }
}
