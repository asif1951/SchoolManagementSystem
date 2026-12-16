<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The public website's visitor counter. The page calls this once it has loaded, so counting never holds a page up.
 * A browser is counted once a day (a cookie holds the day it was counted), and crawlers are not counted.
 */
class VisitorController extends Controller
{
    private const COOKIE = 'visited_on';

    private const ROBOTS = '/bot|crawl|spider|slurp|headless|lighthouse|preview|facebookexternalhit|curl|wget|python|monitor|uptime/i';

    public function __invoke(Request $request): JsonResponse
    {
        // the school's day, not the server's
        $now = CarbonImmutable::now('Asia/Dhaka');
        $today = $now->toDateString();

        $agent = (string) $request->userAgent();
        $count = $agent !== '' && ! preg_match(self::ROBOTS, $agent) && $request->cookie(self::COOKIE) !== $today;

        if ($count) {
            // one statement, so two visitors in the same instant are two visitors
            DB::table('site_visits')->upsert([['day' => $today, 'visitors' => 1]], ['day'], ['visitors' => DB::raw('visitors + 1')]);
        }

        $response = response()->json(self::totals($now));

        if ($count) {
            $response->cookie(self::COOKIE, $today, (int) ceil($now->diffInMinutes($now->endOfDay())) + 1);
        }

        return $response;
    }

    /** @return array{today: int, week: int, month: int, year: int, total: int} */
    public static function totals(CarbonImmutable $now): array
    {
        $today = $now->toDateString();

        $sum = DB::table('site_visits')->selectRaw(
            'coalesce(sum(case when day = ? then visitors end), 0) as today,
             coalesce(sum(case when day >= ? then visitors end), 0) as week,
             coalesce(sum(case when day >= ? then visitors end), 0) as month,
             coalesce(sum(case when day >= ? then visitors end), 0) as year,
             coalesce(sum(visitors), 0) as total',
            [$today, $now->startOfWeek(CarbonImmutable::SATURDAY)->toDateString(), $now->startOfMonth()->toDateString(), $now->startOfYear()->toDateString()],
        )->first();

        return array_map('intval', (array) $sum);
    }

    /** The admin dashboard's box: the totals, and every one of the last 30 days, a day nobody came included. */
    public static function forDashboard(): array
    {
        $now = CarbonImmutable::now('Asia/Dhaka');
        $first = $now->subDays(29);
        $days = DB::table('site_visits')->where('day', '>=', $first->toDateString())->pluck('visitors', 'day');

        return self::totals($now) + ['days' => array_map(function (int $i) use ($first, $days) {
            $d = $first->addDays($i);

            return ['label' => $d->format('d M'), 'value' => (int) ($days[$d->toDateString()] ?? 0)];
        }, range(0, 29))];
    }
}
