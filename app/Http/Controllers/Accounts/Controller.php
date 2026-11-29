<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller as Base;
use App\Models\User;
use Illuminate\Http\Request;

abstract class Controller extends Base
{
    /** the user, who must hold one of these abilities */
    protected function need(Request $request, string ...$abilities): User
    {
        $user = $request->user();
        abort_unless($user && collect($abilities)->contains(fn ($a) => $user->canDo($a)), 403);

        return $user;
    }

    protected function viewer(Request $request): array
    {
        $user = $this->need($request, 'accounts.view', 'accounts.setup');

        return ['setup' => $user->canDo('accounts.setup'), 'close' => $user->canDo('accounts.year_close')];
    }

    protected function tidy(Request $request, string ...$fields): void
    {
        foreach ($fields as $f) {
            if ($request->filled($f)) {
                $request->merge([$f => trim((string) preg_replace('/\s+/u', ' ', (string) $request->input($f)))]);
            }
        }
    }
}
