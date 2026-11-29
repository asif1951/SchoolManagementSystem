<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller as Base;
use App\Models\User;
use App\Support\Normalize;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

abstract class Controller extends Base
{
    /** the user, who must hold one of these abilities */
    protected function need(Request $request, string ...$abilities): User
    {
        $user = $request->user();
        abort_unless($user && collect($abilities)->contains(fn ($a) => $user->canDo($a)), 403);

        return $user;
    }

    /** a Bangladeshi mobile number written the usual way (01XXXXXXXXX), or a message */
    protected function mobile(?string $value, string $field = 'phone'): ?string
    {
        if (blank($value)) {
            return null;
        }

        $digits = (string) Normalize::mobile($value);

        if (! preg_match('/^1[3-9]\d{8}$/', $digits)) {
            throw ValidationException::withMessages([$field => 'Enter a valid mobile number (01XXXXXXXXX).']);
        }

        return '0' . $digits;
    }

    /** text with tidy spacing, so the same name typed twice is the same name */
    protected function tidy(Request $request, string ...$fields): void
    {
        foreach ($fields as $f) {
            if ($request->filled($f)) {
                $request->merge([$f => trim((string) preg_replace('/\s+/u', ' ', (string) $request->input($f)))]);
            }
        }
    }

    protected function like(string $text): string
    {
        return '%' . addcslashes($text, '%_\\') . '%';
    }
}
