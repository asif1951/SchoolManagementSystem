<?php

namespace App\Http\Controllers;

use App\Models\WebsiteAbout;
use App\Support\Picture;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The "Our Vision & Mission" page: what the website shows, and the screen where the office writes it. */
class VisionMissionController extends Controller
{
    public function show()
    {
        return Inertia::render('PublicVision', ['content' => $this->content()]);
    }

    public function edit()
    {
        return Inertia::render('WebsiteManagement/VisionMission', ['content' => $this->content()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'vision' => ['nullable', 'string', 'max:5000'],
            'mission' => ['nullable', 'string', 'max:5000'],
            'core_values' => ['nullable', 'string', 'max:5000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:20480'],
            'remove_photo' => ['boolean'],
        ]);

        $about = WebsiteAbout::current();
        $about->fill(['vision' => $data['vision'] ?? null, 'mission' => $data['mission'] ?? null, 'core_values' => $data['core_values'] ?? null]);
        $old = $about->vision_image;
        if ($request->hasFile('photo')) {
            $about->vision_image = Picture::store($request->file('photo'), 'website/about');
        } elseif ($request->boolean('remove_photo')) {
            $about->vision_image = null;
        }
        $about->save();
        if ($old && $old !== $about->vision_image) {
            Picture::delete($old);
        }

        return back()->with('success', 'Vision & Mission saved.');
    }

    private function content(): array
    {
        // reading the page never writes a row
        $about = WebsiteAbout::query()->orderBy('id')->first();

        return [
            'vision' => $about?->vision,
            'mission' => $about?->mission,
            'core_values' => $about?->core_values,
            'photo' => $about?->vision_image,
        ];
    }
}
