<?php

namespace App\Http\Controllers;

use App\Models\WebsiteAbout;
use App\Models\WebsiteHero;
use App\Support\Picture;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The photos of the home page: the slider at the top and the photo of the Welcome section. */
class WebsiteHeroController extends Controller
{
    public const MAX_SLIDES = 15;

    public function edit()
    {
        return Inertia::render('WebsiteManagement/HomePage', [
            'slides' => $this->slides(WebsiteHero::current()),
            'welcomePhoto' => WebsiteAbout::query()->orderBy('id')->value('about_image'),
            'max' => self::MAX_SLIDES,
        ]);
    }

    /**
     * The whole slider in one go, as it should be from now on: each entry is a photo already there (`path`) or a new
     * one (`photo`), in order, with its caption. A photo left out, or changed for another, is removed.
     */
    public function saveSlides(Request $request)
    {
        $data = $request->validate([
            'slides' => ['nullable', 'array', 'max:' . self::MAX_SLIDES],
            'slides.*.path' => ['nullable', 'string', 'distinct'],
            'slides.*.photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp'],
            'slides.*.caption' => ['nullable', 'string', 'max:200'],
        ], ['slides.*.photo.mimes' => 'Choose a JPG, PNG or WebP photo.', 'slides.max' => 'The slider holds ' . self::MAX_SLIDES . ' photos.']);

        $hero = WebsiteHero::current();
        $had = array_column($this->slides($hero), 'path');
        $slides = [];

        foreach ($data['slides'] ?? [] as $entry) {
            if (isset($entry['photo'])) {
                $path = Picture::store($entry['photo'], 'website/hero');
            } elseif (in_array($entry['path'] ?? null, $had, true)) {
                $path = $entry['path'];
            } else {
                continue;
            }
            $slides[] = ['path' => $path, 'caption' => $entry['caption'] ?? null];
        }

        $this->save($hero, $slides);
        Picture::delete(array_filter(array_diff($had, array_column($slides, 'path')), fn ($p) => str_starts_with($p, 'website/hero/')));

        return back()->with('success', 'The slider was saved.');
    }

    public function setWelcomePhoto(Request $request)
    {
        $file = $this->photo($request);
        $about = WebsiteAbout::current();
        $old = $about->about_image;
        $about->update(['about_image' => Picture::store($file, 'website/about')]);
        Picture::delete($old);

        return back()->with('success', 'The Welcome photo was saved.');
    }

    public function removeWelcomePhoto()
    {
        $about = WebsiteAbout::current();
        $old = $about->about_image;
        $about->update(['about_image' => null]);
        Picture::delete($old);

        return back()->with('success', 'The Welcome photo was removed.');
    }

    private function photo(Request $request)
    {
        return $request->validate(
            ['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp']],
            ['photo.mimes' => 'Choose a JPG, PNG or WebP photo.'],
        )['photo'];
    }

    /** @return list<array{path:string,caption:?string}> before the first change, the single photo of the older form */
    private function slides(WebsiteHero $hero): array
    {
        return $hero->slides ?? ($hero->hero_image ? [['path' => $hero->hero_image, 'caption' => $hero->hero_title]] : []);
    }

    private function save(WebsiteHero $hero, array $slides): void
    {
        // the first photo is also the banner of the pages that read hero_image (Teachers)
        $hero->update(['slides' => $slides ?: null, 'hero_image' => $slides[0]['path'] ?? null]);
    }
}
