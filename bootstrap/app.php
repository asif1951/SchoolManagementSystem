<?php

use App\Http\Middleware\RoleMiddleware;   // ✅ নতুন import
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // ✅ Existing web middleware
        $middleware->web(prepend: [
            \App\Http\Middleware\ServePublicPage::class,
        ], append: [
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        // delivery receipts come from the SMS gateways' servers, not from a page of ours
        $middleware->validateCsrfTokens(except: ['sms/receipt/*']);

        // the public site's language is a plain cookie the page itself writes
        $middleware->encryptCookies(except: ['publicLang']);

        // ✅ Role middleware alias register
        $middleware->alias([
            'role'   => RoleMiddleware::class,
            'bangla' => \App\Http\Middleware\TranslatePublicPage::class,
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // A business rule that refuses an action (for example a transferred student being made active by the edit form)
        // is shown to the person as a message, not as a crash.
        $exceptions->render(function (\DomainException $e, \Illuminate\Http\Request $request) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        });
    })->create();