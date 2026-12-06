<?php

namespace App\Http\Controllers\Library;

use App\Http\Controllers\Controller;
use App\Services\Library\Inventory;
use App\Services\Library\LibraryException;
use Closure;
use Illuminate\Http\Request;

/** What every library controller shares: the permission check and turning a broken rule into an error toast. */
abstract class LibraryController extends Controller
{
    protected function scoped(string $scope): string
    {
        abort_unless(isset(Inventory::SCOPES[$scope]), 404);

        return $scope;
    }

    /** $level: view (needs view or manage) | manage */
    protected function allow(Request $request, string $scope, string $level = 'view'): void
    {
        $u = $request->user();
        abort_unless($u->canDo("library.{$scope}.manage") || ($level === 'view' && $u->canDo("library.{$scope}.view")), 403);
    }

    protected function setup(Request $request): void
    {
        abort_unless($request->user()->canDo('library.setup'), 403);
    }

    protected function can(Request $request, string $scope): array
    {
        $u = $request->user();

        return ['manage' => $u->canDo("library.{$scope}.manage"), 'setup' => $u->canDo('library.setup')];
    }

    /** run a change; a broken library rule comes back as an error toast, success as a success toast */
    protected function attempt(Closure $work, string $done)
    {
        try {
            $work();
        } catch (LibraryException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $done);
    }

    protected function from(Request $request): array
    {
        $ok = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';

        return [$ok($request->input('from')), $ok($request->input('to'))];
    }
}
