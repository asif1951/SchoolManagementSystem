<?php

namespace App\Providers;

use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // one calendar per request, so its days are worked out once
        $this->app->scoped(\App\Services\AcademicCalendar::class);
        $this->app->scoped(\App\Services\Teaching\Calendar::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Pay Fees Online. Counted by student first: a mobile network puts thousands of families behind one address.
        RateLimiter::for('fee-lookup', fn (Request $r) => [
            Limit::perMinute(15)->by('fee-student:' . mb_substr((string) (is_string($id = $r->input('student_id')) ? trim($id) : ''), 0, 30)),
            Limit::perMinute(600)->by('fee-ip:' . $r->ip()),
        ]);
        RateLimiter::for('fee-status', fn (Request $r) => Limit::perMinute(60)->by('fee-status:' . $r->route('token')));

        // the public website's writing is translated to Bangla as soon as it is saved
        foreach (array_keys(\App\Services\Translator::sources()) as $model) {
            $model::saved(fn ($row) => \App\Services\Translator::saved($row));
        }

        // No Vite::prefetch: it made every visitor, the public site's included, download the scripts of all 200+ pages.
        // Each page loads its own files when opened, and the browser keeps them for a year.

        // ->orderByClass('c.class_name'): school order (Play, KG, 1, 2 … 10) inside the query, so paging stays right.
        // A name that no class carries comes last.
        \Illuminate\Database\Query\Builder::macro('orderByClass', function (string $column = 'class_name', string $direction = 'asc') {
            /** @var \Illuminate\Database\Query\Builder $this */
            $names = SchoolClass::sortNames(\Illuminate\Support\Facades\DB::table('classes')->distinct()->pluck('class_name'))->all();

            if ($names) {
                $field = 'FIELD(' . $this->grammar->wrap($column) . ', ' . implode(', ', array_fill(0, count($names), '?')) . ')';
                $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';
                $this->orderByRaw("{$field} = 0", $names)->orderByRaw("{$field} {$direction}", $names);
            }

            return $this->orderBy($column, $direction);
        });

        // Every ability in config/abilities.php becomes a Gate, so routes can use
        // ->middleware('can:fees.collect') and code can use $user->can('fees.collect', $class).
        foreach (config('abilities.groups', []) as $abilities) {
            foreach (array_keys($abilities) as $ability) {
                Gate::define($ability, fn (User $user, SchoolClass|int|null $class = null) => $user->canDo($ability, $class));
            }
        }
    }
}
