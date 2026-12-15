<?php

namespace App\Http\Middleware;

use App\Services\Translator;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Tighten\Ziggy\BladeRouteGenerator;

/**
 * A visitor who chose BNG on the public website gets what the school wrote in Bangla too: the page's data is
 * translated on the way out. Everyone else is not touched at all.
 */
class TranslatePublicPage
{
    /** the fields that hold writing; ids, slugs, choices a form sends back, phones and addresses of mail are not here */
    private const FIELDS = [
        'title', 'subtitle', 'description', 'excerpt', 'body', 'message', 'history', 'mission', 'vision', 'core_values',
        'name', 'designation', 'department', 'qualification', 'experience', 'bio', 'location', 'text', 'address',
        'motto', 'short_description', 'office_hours', 'image_alt', 'schoolName', 'hero_title', 'hero_subtitle', 'hero_image_alt', 'button1_text', 'button2_text', 'label', 'intro',
    ];

    /** parts of a page that are about the visitor or the machinery, not the school's writing */
    private const SKIP = ['auth', 'filters', 'i18n', 'flash', 'errors'];

    /** what a visitor typed about themselves and sends back in a form: never changed, never sent out */
    private const PRIVATE = ['verified', 'values'];

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if ($request->cookie('publicLang') !== 'bn' || ! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return $response;
        }

        if ($response instanceof JsonResponse && $response->headers->has('X-Inertia')) {
            $page = $response->getData();
            $page->props = $this->translate($page->props);

            return $response->setData($page);
        }

        $view = $response->original ?? null;
        if ($view instanceof View && isset($view->getData()['page'])) {
            $page = $view->getData()['page'];
            $props = json_decode((string) json_encode($page['props']));
            $page['props'] = (array) $this->translate($props);
            // the view is rendered a second time, and Ziggy prints the whole route list only the first time
            BladeRouteGenerator::$generated = false;
            $response->setContent($view->with('page', $page)->render());
            $response->original = $view;      // still a view to whoever asks, not a string
        }

        return $response;
    }

    /** @param object $props the page's data as decoded JSON */
    private function translate(object $props): mixed
    {
        // the Bangla name the office typed comes first
        if (! empty($props->school->name_bn)) {
            $props->school->name = $props->school->name_bn;
        }

        $segments = [];
        $this->walk($props, function (string $value) use (&$segments) {
            array_push($segments, ...Translator::segments($value));

            return $value;
        });

        [$bangla, $waiting] = Translator::lookup($segments);
        if ($bangla) {
            $this->walk($props, fn (string $value) => Translator::apply($value, $bangla));
        }
        if ($waiting && config('services.translate.enabled')) {
            app()->terminating(fn () => Translator::fill());
            // the page asks again shortly and then has the Bangla
            $props->translationPending = true;
        }

        return $this->plain($props);
    }

    private function walk(object|array &$node, Closure $change, int $depth = 0): void
    {
        foreach ($node as $key => &$value) {
            if (($depth === 0 && in_array($key, self::SKIP, true)) || in_array($key, self::PRIVATE, true)) {
                continue;
            }
            if (is_object($value) || is_array($value)) {
                $this->walk($value, $change, $depth + 1);
            } elseif (is_string($value) && in_array($key, self::FIELDS, true)) {
                $value = $change($value);
            }
        }
    }

    /** arrays again (the root view reads them so), but an empty object stays an object */
    private function plain(mixed $value): mixed
    {
        if (is_object($value)) {
            $array = array_map($this->plain(...), (array) $value);

            return $array === [] ? (object) [] : $array;
        }

        return is_array($value) ? array_map($this->plain(...), $value) : $value;
    }
}
