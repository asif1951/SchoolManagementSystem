<?php

namespace App\Http\Controllers;

use App\Models\Hr\Employee;
use App\Models\WebsiteHero;
use App\Models\WebsiteAbout;
use App\Models\Notice;
use App\Models\WebsiteEvent;
use App\Models\SchoolClass;
use App\Models\Gallery;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class HomeController extends Controller
{
    /** what the home page shows of a person */
    private const TEACHER_FIELDS = ['id', 'name', 'designation', 'department', 'qualification', 'photo', 'bio', 'phone', 'whatsapp', 'email'];

    public function index()
    {
        // Everything cached here is a plain array in the shape the page receives, never a model or collection: what comes
        // out of the cache is then exactly what went in, whichever cache store is used and whatever a later release
        // renames. (A changed shape needs a new cache key.)

        // ✅ Hero — null while none is saved
        $hero = Cache::remember('home.hero.v3', 60, fn () => $this->hero());

        // ✅ About — null while none is saved
        $about = Cache::remember('home.about.v2', 60, fn () => $this->about());

        // ============================================================
        // ✅ NOTICES — backend pagination
        // ============================================================
        $noticesPerPage = 10;
        $noticesPage    = (int) request()->get('notices_page', 1);
        if ($noticesPage < 1) $noticesPage = 1;

        if (class_exists(Notice::class)) {
            $noticesPaginator = Notice::where('status', 'published')
                ->orderBy('featured', 'desc')
                ->orderBy('notice_date', 'desc')
                ->paginate(
                    $noticesPerPage,
                    ['id', 'title', 'description', 'notice_date', 'featured'],
                    'notices_page',
                    $noticesPage
                )
                ->withQueryString();
        } else {
            $noticesPaginator = new \Illuminate\Pagination\LengthAwarePaginator(
                [],
                0,
                $noticesPerPage,
                $noticesPage,
                ['path' => request()->url(), 'pageName' => 'notices_page']
            );
        }

        $notices = [
            'data' => collect($noticesPaginator->items())->map(fn ($n) => [
                'id'          => $n->id,
                'title'       => $n->title,
                'description' => $n->description,
                'notice_date' => $n->notice_date ? \Carbon\Carbon::parse($n->notice_date)->format('Y-m-d') : null,
                'featured'    => (bool) $n->featured,
            ])->values(),
            'meta' => [
                'current_page'  => $noticesPaginator->currentPage(),
                'last_page'     => $noticesPaginator->lastPage(),
                'per_page'      => $noticesPaginator->perPage(),
                'total'         => $noticesPaginator->total(),
                'from'          => $noticesPaginator->firstItem(),
                'to'            => $noticesPaginator->lastItem(),
                'prev_page_url' => $noticesPaginator->previousPageUrl(),
                'next_page_url' => $noticesPaginator->nextPageUrl(),
            ],
        ];

        // ============================================================
        // ✅ EVENTS — backend pagination
        // ============================================================
        // events whose day has passed are the news; the others are still to come (kept for the day, cleared when one is saved)
        $events = WebsiteEvent::forHome();

        // ✅ Teachers — the first four people HR shows on the website (Employee::website() already returns arrays)
        $teachers = Cache::remember('home.teachers.v3', 60, fn () => Employee::website('teacher')->take(4)
            ->map(fn (array $t) => Arr::only($t, self::TEACHER_FIELDS))->values()->all());

        // ============================================================
        // ✅ GALLERY — backend pagination
        // ============================================================
        $galleryPerPage = 11;
        $galleryPage    = (int) request()->get('gallery_page', 1);
        if ($galleryPage < 1) $galleryPage = 1;

        if (class_exists(Gallery::class)) {
            $galleriesPaginator = Gallery::latest()
                ->paginate($galleryPerPage, ['id', 'title', 'image'], 'gallery_page', $galleryPage)
                ->withQueryString();
        } else {
            $galleriesPaginator = new \Illuminate\Pagination\LengthAwarePaginator(
                [],
                0,
                $galleryPerPage,
                $galleryPage,
                ['path' => request()->url(), 'pageName' => 'gallery_page']
            );
        }

        $galleries = [
            'data' => collect($galleriesPaginator->items())->map(fn ($g) => [
                'id'    => $g->id,
                'title' => $g->title,
                'image' => $g->image,
            ])->values(),
            'meta' => [
                'current_page'  => $galleriesPaginator->currentPage(),
                'last_page'     => $galleriesPaginator->lastPage(),
                'per_page'      => $galleriesPaginator->perPage(),
                'total'         => $galleriesPaginator->total(),
                'from'          => $galleriesPaginator->firstItem(),
                'to'            => $galleriesPaginator->lastItem(),
                'prev_page_url' => $galleriesPaginator->previousPageUrl(),
                'next_page_url' => $galleriesPaginator->nextPageUrl(),
                'links'         => collect($galleriesPaginator->linkCollection())->map(fn ($l) => [
                    'url'    => $l['url'],
                    'label'  => $l['label'],
                    'active' => (bool) $l['active'],
                ])->values(),
            ],
        ];

        // ============================================================
        // ✅ DYNAMIC STATS
        // ============================================================
        $currentYear = (int) date('Y');

        $totalStudents = Cache::remember('home_total_students_' . $currentYear, 60, function () use ($currentYear) {
            $query = DB::table('students')->whereNull('deleted_at');
            $query->where('academic_year', (string) $currentYear);
            $query->where('status', 'active');
            return $query->count();
        });

        $totalTeachers = Cache::remember('home_total_teachers', 60, function () {
            return Employee::teachers()->count();
        });

        $totalClasses = Cache::remember('home_total_classes_' . $currentYear, 60, function () use ($currentYear) {
            $query = DB::table('classes');
            $query->where('status', 'active');
            $query->where('academic_year', (string) $currentYear);
            return $query->distinct()->count('class_name');
        });

        $yearsOfExcellence = Cache::remember('home_years_of_excellence_' . $currentYear, 60, function () use ($currentYear) {
            $establishedYear = 2009;
            $setting = DB::table('website_settings')->first();
            if ($setting && !empty($setting->established_year)) {
                $establishedYear = (int) $setting->established_year;
            }
            $diff = $currentYear - $establishedYear;
            return $diff > 0 ? $diff : 0;
        });

        // ============================================================
        // RENDER
        // ============================================================
        return Inertia::render('Welcome', [
            'canLogin'       => \Route::has('login'),
            'canRegister'    => \Route::has('register'),
            'laravelVersion' => \Illuminate\Foundation\Application::VERSION,
            'phpVersion'     => PHP_VERSION,

            'hero'  => $hero,
            'about' => $about,

            // ✅ Paginated notices { data, meta }
            'notices' => $notices,

            'newsEvents' => $events['past'],
            'upcomingEvents' => $events['upcoming'],

            'teachers' => $teachers,

            'teachersCount' => count($teachers),

            'achievements' => \App\Models\Achievement::latestForHome(),
            'leaders' => (object) \App\Models\LeaderMessage::forHome(),
            'reasons' => \App\Models\StudyReason::forHome(),

            // ✅ Paginated galleries { data, meta }
            'galleries' => $galleries,

            // in the page from the start, so the box never shows a blank; the count itself is made after the page has loaded
            'visitorTotals' => VisitorController::totals(\Carbon\CarbonImmutable::now('Asia/Dhaka')),

            'stats' => [
                'students'          => $totalStudents,
                'teachers'          => $totalTeachers,
                'classes'           => $totalClasses,
                'yearsOfExcellence' => $yearsOfExcellence,
            ],
        ]);
    }

    private function hero(): ?array
    {
        $hero = WebsiteHero::query()->first();

        if (! $hero) {
            return null;
        }

        $button = fn (int $n) => [
            'show' => (bool) $hero->{"button{$n}_show"},
            'text' => $hero->{"button{$n}_text"},
            'type' => $hero->{"button{$n}_type"},
            'page' => $this->normalizePage($hero->{"button{$n}_page"}),
            'url'  => $hero->{"button{$n}_url"},
        ];

        return [
            'title'     => $hero->hero_title,
            'subtitle'  => $hero->hero_subtitle,
            'image'     => $hero->hero_image,
            'image_alt' => $hero->hero_image_alt,
            'slides'    => $hero->slides ?? [],
            'button1'   => $button(1),
            'button2'   => $button(2),
        ];
    }

    private function about(): ?array
    {
        $about = WebsiteAbout::query()->first();

        return $about ? [
            'title'       => $about->about_title,
            'subtitle'    => $about->about_subtitle,
            'description' => $about->about_description,
            'image'       => $about->about_image,
            'history'     => $about->school_history,
            'mission'     => $about->mission,
            'vision'      => $about->vision,
            'core_values' => $about->core_values,
        ] : null;
    }

    private function normalizePage(?string $value): ?string
    {
        if (!$value) return $value;

        $aliases = [
            'student-results' => 'result',
            'student_result'  => 'result',
            'student-result'  => 'result',
            'public-result'   => 'result',
            'public_result'   => 'result',
            'result.index'    => 'result',
            'results'         => 'result',
        ];

        $key = strtolower(trim($value));

        return $aliases[$key] ?? $value;
    }
}