<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The pages everyone opens at once on the day of a result, given ready-made to a first-time visitor: no session, no
 * query, nothing rendered. The page is made again every half minute, by one visitor while the others get the last one.
 *
 * Someone who has a session (signed in, or already looking around) always goes the usual way.
 */
class ServePublicPage
{
    private const PAGES = ['/', 'result', 'academic-result', 'class-test-result'];

    private const FRESH = 30;

    private const KEEP = 600;

    public function handle(Request $request, Closure $next)
    {
        if (! $this->mayServe($request)) {
            return $next($request);
        }

        $store = Cache::store(config('cache.public_store'));
        $lang = $request->cookies->get('publicLang') === 'bn' ? 'bn' : 'en';
        // a new release has new script files, so it has pages of its own
        $key = 'page:' . sha1(implode('|', [$request->getSchemeAndHttpHost(), $request->path(), $lang, @filemtime(public_path('build/manifest.json'))]));
        $held = $store->get($key);

        if ($held && $held['at'] > time() - self::FRESH) {
            return $this->page($held['html']);
        }

        $turn = $store->lock($key . ':make', 20);

        if (! $turn->get()) {
            return $held ? $this->page($held['html']) : $next($request);
        }

        try {
            $response = $next($request);
            $html = (string) $response->getContent();

            // a page whose Bangla is still being fetched is not kept
            if ($response->getStatusCode() === 200 && ! str_contains($html, 'translationPending')) {
                // the token belongs to the visitor the page was made for
                $store->put($key, ['at' => time(), 'html' => preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1', $html)], self::KEEP);
            }

            return $response;
        } finally {
            $turn->release();
        }
    }

    private function mayServe(Request $request): bool
    {
        if (! config('cache.public_pages') || ! $request->isMethod('GET') || $request->headers->has('X-Inertia')
            || $request->query->count() || ! in_array($request->path(), self::PAGES, true) || $request->cookies->has(config('session.cookie'))) {
            return false;
        }

        // "remember me": signed in, though the session is gone
        foreach ($request->cookies->keys() as $name) {
            if (str_starts_with((string) $name, 'remember_')) {
                return false;
            }
        }

        return true;
    }

    private function page(string $html)
    {
        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-cache, private', 'Vary' => 'X-Inertia']);
    }
}
