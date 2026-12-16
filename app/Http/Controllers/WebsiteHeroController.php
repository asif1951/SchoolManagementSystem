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

    public function addSlide(Request $request)
    {
        $file = $this->photo($request);
        $hero = WebsiteHero::current();
        $slides = $this->slides($hero);

        if (count($slides) >= self::MAX_SLIDES) {
            return back()->withErrors(['photo' => 'The slider holds ' . self::MAX_SLIDES . ' photos. Remove one first.']);
        }

        $slides[] = ['path' => Picture::store($file, 'website/hero'), 'caption' => null];
        $this->save($hero, $slides);

        return back();
    }

    /** the new order and captions; a photo left out of the list is removed */
    public function updateSlides(Request $request)
    {
        $data = $request->validate([
            'slides' => ['present', 'array', 'max:' . self::MAX_SLIDES],
            'slides.*.path' => ['required', 'string', 'distinct'],
            'slides.*.caption' => ['nullable', 'string', 'max:200'],
        ]);

        $hero = WebsiteHero::current();
        $had = array_column($this->slides($hero), 'path');
        // only photos that are already in the slider can stay in it
        $slides = array_values(array_map(fn ($s) => ['path' => $s['path'], 'caption' => $s['caption'] ?? null],
            array_filter($data['slides'], fn ($s) => in_array($s['path'], $had, true))));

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
