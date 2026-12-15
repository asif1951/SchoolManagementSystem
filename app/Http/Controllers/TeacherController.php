<?php

namespace App\Http\Controllers;

use App\Models\Hr\Employee;
use App\Models\WebsiteHero;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** The public Teachers page. The people on it are HR records with "Show on website" switched on. */
class TeacherController extends Controller
{
    public function publicIndex(Request $request)
    {
        $all = Employee::website();
        $search = mb_substr(trim((string) $request->input('search')), 0, 80);
        $department = (string) $request->input('department', 'all');
        // typed in Bangla: the English writings whose translation holds these words are searched for too
        $also = \App\Services\Translator::sourcesLike($search);

        $teachers = $all
            ->when($search !== '', fn ($c) => $c->filter(fn ($t) => mb_stripos("{$t['name']} {$t['designation']} {$t['department']}", $search) !== false
                || array_intersect([$t['name'], $t['designation'], $t['department']], $also)))
            ->when($department !== '' && $department !== 'all', fn ($c) => $c->where('department', $department))
            ->values();

        $settings = DB::table('website_settings')->first();

        return Inertia::render('Teachers', [
            'teachers'    => $teachers,
            // display order 1 and 2 are shown as featured cards
            'featured'    => $teachers->filter(fn ($t) => in_array($t['order'], [1, 2], true))->sortBy('order')->values(),
            'schoolName'  => $settings->school_name ?? config('app.name'),
            'schoolLogo'  => $settings->school_logo ?? null,
            'departments' => $all->pluck('department')->filter()->unique()->sort()->values(),
            'hero'        => WebsiteHero::first(),
            'filters'     => ['search' => $search, 'department' => $department],
        ]);
    }
}
