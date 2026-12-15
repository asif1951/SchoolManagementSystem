<?php

namespace App\Http\Controllers;

use App\Models\LeaderMessage;
use App\Support\Picture;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The public page of one of the school's leaders (chairman, principal), and the screen where the office writes it. */
class LeaderMessageController extends Controller
{
    public function show(string $role)
    {
        return Inertia::render('PublicLeader', ['leader' => $this->content($role), 'kind' => $this->kind($role)]);
    }

    public function edit(string $role)
    {
        return Inertia::render('WebsiteManagement/Leader', ['leader' => $this->content($role), 'kind' => $this->kind($role)]);
    }

    public function update(Request $request, string $role)
    {
        $kind = $this->kind($role);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'designation' => ['nullable', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:10000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:25600'],
            'remove_photo' => ['boolean'],
        ], ['name.required' => 'Write the '.strtolower($kind['person']).'\'s name.']);

        $leader = LeaderMessage::firstOrNew(['role' => $role]);
        $old = $leader->photo;
        $leader->fill(['name' => $data['name'], 'designation' => $data['designation'] ?? null, 'message' => $data['message'] ?? null]);
        if ($request->hasFile('photo')) {
            $leader->photo = Picture::store($request->file('photo'), 'website/leaders', 1200);
        } elseif ($request->boolean('remove_photo')) {
            $leader->photo = null;
        }
        $leader->save();
        if ($old && $old !== $leader->photo) {
            Picture::delete($old);
        }

        return back()->with('success', 'The '.strtolower($kind['person']).'\'s message was saved.');
    }

    /** @return array{person: string, title: string, url: string, edit: string} */
    private function kind(string $role): array
    {
        return LeaderMessage::KINDS[$role] ?? abort(404);
    }

    private function content(string $role): ?array
    {
        $this->kind($role);

        return LeaderMessage::query()->where('role', $role)->first()?->only(['name', 'designation', 'photo', 'message']);
    }
}
