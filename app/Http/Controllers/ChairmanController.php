<?php

namespace App\Http\Controllers;

use App\Models\LeaderMessage;
use App\Support\Picture;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The "Honorable Chairman" page, and the screen where the office writes it. */
class ChairmanController extends Controller
{
    public function show()
    {
        return Inertia::render('PublicChairman', ['chairman' => $this->content()]);
    }

    public function edit()
    {
        return Inertia::render('WebsiteManagement/Chairman', ['chairman' => $this->content()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'designation' => ['nullable', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:10000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:25600'],
            'remove_photo' => ['boolean'],
        ], ['name.required' => 'Write the chairman\'s name.']);

        $chairman = LeaderMessage::firstOrNew(['role' => LeaderMessage::CHAIRMAN]);
        $old = $chairman->photo;
        $chairman->fill(['name' => $data['name'], 'designation' => $data['designation'] ?? null, 'message' => $data['message'] ?? null]);
        if ($request->hasFile('photo')) {
            $chairman->photo = Picture::store($request->file('photo'), 'website/leaders', 1200);
        } elseif ($request->boolean('remove_photo')) {
            $chairman->photo = null;
        }
        $chairman->save();
        if ($old && $old !== $chairman->photo) {
            Picture::delete($old);
        }

        return back()->with('success', 'The chairman\'s message was saved.');
    }

    private function content(): ?array
    {
        return LeaderMessage::query()->where('role', LeaderMessage::CHAIRMAN)->first()?->only(['name', 'designation', 'photo', 'message']);
    }
}
