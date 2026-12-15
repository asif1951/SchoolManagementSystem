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
    /**
     * What is never translated, by the name of the field. Everything else the page carries that reads as writing is:
     * the school keeps adding things, and a list of the words to translate would always be one behind.
     */
    private const KEEP_FIELDS = '/(^|_)(id|ids|url|urls|href|link|links|src|image|images|photo|photos|cover|thumbnail|video|path|file|files|email|phone|mobile|token|hash|slug|code|locale|status|type|kind|kinds|role|page|route|key|keys|icon|color|colour|date|dates|at|time|order|position|count|total|year|years|session|sessions|options|fields|classNames|online_kinds|category|categories|meta|filters|version|component|csrf|eiin|institution_code|established_year)$/i';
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

    private function walk(object|array &$node, Closure $change, int $depth = 0, string $field = ''): void
    {
        foreach ($node as $key => &$value) {
            // the items of a list are named after the list
            $name = is_int($key) ? $field : (string) $key;
            if ($depth === 0 && in_array($key, self::SKIP, true)) {
                continue;
            }
            if (in_array($key, self::PRIVATE, true) || ($name !== '' && preg_match(self::KEEP_FIELDS, $name))) {
                continue;
            }
            if (is_object($value) || is_array($value)) {
                $this->walk($value, $change, $depth + 1, $name);
            } elseif (is_string($value) && $this->isWriting($value)) {
                $value = $change($value);
            }
        }
    }

    /** words meant to be read: not an address, a path, a date, a number, or a one-word setting such as "published" */
    private function isWriting(string $value): bool
    {
        $v = trim($value);

        return $v !== ''
            && preg_match('/[A-Za-z]{2}/', $v)
            && ! preg_match('/^[a-z0-9_.\-]+$/', $v)
            && ! preg_match('~^\d{4}-\d{2}-\d{2}([T ][\d:.]+Z?)?$~', $v)
            && ! (preg_match('~^\S+$~', $v) && str_contains($v, '/'))
            && ! preg_match('~^(https?://|mailto:|tel:)~i', $v);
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
