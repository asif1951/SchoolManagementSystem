<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use App\Models\Hr\Employee;
use App\Models\Student;
use App\Models\SchoolClass;
use App\Models\Notice;
use App\Models\WebsiteEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class DashboardController extends Controller
{
    /**
     * How long the (heavy) year statistics are cached. Short enough that the
     * numbers stay fresh, long enough that refreshing the page costs 1 query.
     */
    private const CACHE_SECONDS = 60;

    public function index(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user?->role === 'admin';

        // ============================================================
        // ✅ SELECTED YEAR (default = current year, can be changed)
        // ============================================================
        $currentYear = (int) now()->year;

        $selectedYear = (int) $request->input('year', $currentYear);
        if ($selectedYear < 2000 || $selectedYear > 2100) {
            $selectedYear = $currentYear;
        }

        // Year statistics are identical for every admin, so compute them once.
        $payload = Cache::remember(
            "dashboard.payload.{$selectedYear}.{$currentYear}",
            self::CACHE_SECONDS,
            fn () => $this->buildPayload($selectedYear, $currentYear)
        );

        [$range, $from, $to] = $this->period($request);

        return Inertia::render('Dashboard', [
            'isAdmin' => $isAdmin,
            'visitors' => VisitorController::forDashboard(),
            'period'  => Cache::remember("dashboard.period.{$range}.{$from}.{$to}", self::CACHE_SECONDS, fn () => $this->periodSummary($range, $from, $to)),

            // what visitors wrote on the Contact page: never cached, and only for those who may read them
            'messages' => $user?->canDo('website.manage') ? ContactMessage::orderByDesc('id')->limit(5)->get(['id', 'name', 'phone', 'email', 'subject', 'message', 'status', 'created_at'])
                ->map(fn (ContactMessage $m) => ['message' => Str::limit(Str::squish($m->message), 140), 'ago' => $m->created_at?->diffForHumans()] + $m->toArray()) : null,

            // Per-user part — never cached.
            'user' => [
                'id'    => $user?->id,
                'name'  => $user?->name,
                'email' => $user?->email,
                'role'  => $user?->role,
            ],
        ] + $payload);
    }

    /** today | week | month | year | custom  ->  [name, from, to] as Y-m-d (school time) */
    private function period(Request $request): array
    {
        $now = now('Asia/Dhaka');
        $range = in_array($request->input('range'), ['today', 'week', 'month', 'year', 'custom'], true) ? $request->input('range') : 'month';

        if ($range === 'custom') {
            try {
                $from = \Carbon\Carbon::parse((string) $request->input('from'), 'Asia/Dhaka')->startOfDay();
                $to = \Carbon\Carbon::parse((string) $request->input('to'), 'Asia/Dhaka')->startOfDay();
            } catch (\Throwable) {
                $from = $now->copy()->startOfMonth();
                $to = $now->copy()->startOfDay();
            }
            if ($to->lt($from)) {
                [$from, $to] = [$to, $from];
            }
            if ($from->diffInDays($to) > 1830) {
                $from = $to->copy()->subDays(1830);
            }
        } else {
            $to = $now->copy()->startOfDay();
            $from = match ($range) {
                'today' => $to->copy(),
                'week'  => $now->copy()->startOfWeek(\Carbon\Carbon::SATURDAY)->startOfDay(),
                'year'  => $now->copy()->startOfYear(),
                default => $now->copy()->startOfMonth(),
            };
        }

        return [$range, $from->toDateString(), $to->toDateString()];
    }

    /** Money, attendance and admissions for the chosen dates (the same for every admin, so it is cached). */
    private function periodSummary(string $range, string $from, string $to): array
    {
        $days = (int) \Carbon\Carbon::parse($from)->diffInDays(\Carbon\Carbon::parse($to)) + 1;
        $byMonth = $days > 62;

        $receipts = fn () => DB::table('fee_receipts')->where('status', 'posted')->whereBetween('date', [$from, $to]);
        $fees = $receipts()->selectRaw('COALESCE(SUM(total), 0) as amount, COUNT(*) as n')->first();
        $key = $byMonth ? "DATE_FORMAT(date, '%Y-%m')" : 'date';
        $series = $receipts()->selectRaw("{$key} as k, SUM(total) as total")->groupBy('k')->orderBy('k')->get()
            ->map(fn ($r) => ['label' => $byMonth ? \Carbon\Carbon::parse($r->k . '-01')->format('M y') : \Carbon\Carbon::parse($r->k)->format('d M'), 'total' => (float) $r->total])->all();

        $marks = DB::table('attendance_records')->whereBetween('date', [$from, $to])
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $attendance = collect(['present', 'late', 'absent', 'leave'])->mapWithKeys(fn ($s) => [$s => (int) ($marks[$s] ?? 0)])->all();
        $marked = array_sum($attendance);

        return [
            'range'          => $range,
            'from'           => $from,
            'to'             => $to,
            'days'           => $days,
            'fees'           => (float) $fees->amount,
            'receipts'       => (int) $fees->n,
            'series'         => $series,
            'attendance'     => $attendance,
            'attendanceRate' => $marked ? round(($attendance['present'] + $attendance['late']) * 100 / $marked, 1) : null,
            'admissions'     => Student::whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59'])->count(),
        ];
    }

    /**
     * All year-dependent dashboard data (no per-user values in here).
     */
    private function buildPayload(int $selectedYear, int $currentYear): array
    {

        // ============================================================
        // ✅ HELPER: Dynamic months calculation (for fees & discounts)
        // ============================================================
        $getMonthsElapsed = function ($academicYear) {
            $now = now();
            $currentYear = $now->year;
            $currentMonth = $now->month - 1; // 0 = Jan, 9 = Oct
            $startYear = (int) $academicYear ?: $currentYear;
            $academicStartMonth = 0; // 0 = January (same as Fees page)

            if ($currentYear === $startYear) {
                return max(1, $currentMonth - $academicStartMonth + 1);
            }
            if ($currentYear > $startYear) {
                return 12;
            }
            return 1;
        };

        // ============================================================
        // ✅ AVAILABLE YEARS
        // ============================================================
        $availableYears = collect();

        $availableYears = $availableYears->merge(
            SchoolClass::query()
                ->whereNotNull('academic_year')
                ->distinct()
                ->pluck('academic_year')
        );

        $availableYears = $availableYears->merge(DB::table('fee_dues')->distinct()->pluck('academic_year'));

        $availableYears = $availableYears->merge(
            Notice::query()
                ->whereNotNull('notice_date')
                ->selectRaw('YEAR(notice_date) as yr')
                ->distinct()
                ->pluck('yr')
        );

        $availableYears = $availableYears->merge(
            WebsiteEvent::query()
                ->whereNotNull('event_date')
                ->selectRaw('YEAR(event_date) as yr')
                ->distinct()
                ->pluck('yr')
        );

        $availableYears = $availableYears
            ->filter()
            ->map(fn($y) => (int) $y)
            ->unique()
            ->sortDesc()
            ->values();

        if (! $availableYears->contains($currentYear)) {
            $availableYears = $availableYears->prepend($currentYear)->values();
        }
        if (! $availableYears->contains($selectedYear)) {
            $availableYears = $availableYears->prepend($selectedYear)->values();
        }
        $availableYears = $availableYears->unique()->sortDesc()->values();

        // ============================================================
        // ✅ CORE STATS
        // ============================================================
        $totalStudents  = Student::where('status', 'active')->where('academic_year', (string) $selectedYear)->count();

        $totalTeachers  = Employee::teachers()->count();
        $totalClasses   = SchoolClass::where('status', 'active')->where('academic_year', (string) $selectedYear)->count();
        $totalUsers     = User::where('status', 'active')->count();

        // ============================================================
        // ✅ EXTRA STATS
        // ============================================================
        $activeClasses = SchoolClass::where('status', 'active')->where('academic_year', (string) $selectedYear)->count();

        $studentsThisMonth = Student::where('status', 'active')
            ->where('academic_year', (string) $selectedYear)
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->count();

        $teachersThisMonth = Employee::teachers()
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->count();

        // ============================================================
        // ✅ FEE / FINANCE STATS (valid receipts and raised dues of the session)
        // ============================================================
        $receipts = fn () => DB::table('fee_receipts as r')->join('students as s', 's.id', '=', 'r.student_id')->where('s.academic_year', (string) $selectedYear)->where('r.status', 'posted');
        $dues = fn () => DB::table('fee_dues')->where('academic_year', (string) $selectedYear)->whereNull('cancelled_at');

        $paymentsToday = $receipts()->where('r.date', now('Asia/Dhaka')->toDateString())->count();
        $totalFeesCollected = (float) $receipts()->sum('r.total');
        $totalFeeStructures = DB::table('fee_heads')->where('is_active', true)->count();
        $feesThisYear = $totalFeesCollected;

        $billed = $dues()->selectRaw('COALESCE(SUM(amount), 0) AS amount, COALESCE(SUM(waiver + discount), 0) AS discount')->first();
        $currentYearFeeTotal = (float) $billed->amount;
        $totalDiscount = (float) $billed->discount;
        $discountedStudents = $dues()->where(fn ($q) => $q->where('waiver', '>', 0)->orWhere('discount', '>', 0))->distinct()->count('student_id');
        $netPayable = max(0, $currentYearFeeTotal - $totalDiscount);

        // ============================================================
        // ✅ MONTHLY FEE COLLECTION
        // ============================================================
        $monthlyFees = $receipts()->selectRaw("DATE_FORMAT(r.date, '%Y-%m') as ym, SUM(r.total) as total")->groupBy('ym')->orderBy('ym')->limit(12)->get()
            ->map(fn ($r) => ['month' => $r->ym, 'label' => \Carbon\Carbon::createFromFormat('!Y-m', $r->ym)->format('M Y'), 'total' => (float) $r->total])->toArray();

        // ============================================================
        // ✅ STUDENTS PER CLASS
        // ============================================================
        $studentsByClass = [];
        $classes = SchoolClass::where('status', 'active')
            ->where('academic_year', (string) $selectedYear)
            ->orderByClass()
            ->orderBy('section')
            ->get(['id', 'class_name', 'section']);
        // One grouped query instead of one count per class.
        $classCounts = Student::query()
            ->whereIn('class_id', $classes->pluck('id'))
            ->where('status', 'active')
            ->selectRaw('class_id, COUNT(*) AS total')
            ->groupBy('class_id')
            ->pluck('total', 'class_id');
        $studentsByClass = $classes->map(function ($c) use ($classCounts) {
            $count = (int) ($classCounts[$c->id] ?? 0);

            return [
                'id'         => $c->id,
                'class_name' => $c->class_name,
                'class_label' => $c->class_label,
                'section_label' => $c->section_label,
                'section'    => $c->section ?? '—',
                'label'      => $c->full_label,
                'count'      => $count,
            ];
        })->toArray();

        // ============================================================
        // ✅ RECENT STUDENTS
        // ============================================================
        $recentStudents = [];
        $recentStudents = Student::with('schoolClass:id,class_name,section')
            ->where('academic_year', (string) $selectedYear)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get()
            ->map(fn($s) => [
                'id'            => $s->id,
                'student_name'  => $s->student_name,
                'student_id'    => $s->student_id,
                'student_photo' => $s->student_photo,
                'class'         => $s->schoolClass?->class_name,
                'section'       => $s->schoolClass?->section,
                'roll_number'   => $s->roll_number,
                'created_at'    => optional($s->created_at)->toISOString(),
            ])
            ->toArray();

        // ============================================================
        // ✅ RECENT FEE PAYMENTS
        // ============================================================
        $recentPayments = DB::table('fee_receipts as r')->join('students as s', 's.id', '=', 'r.student_id')->leftJoin('classes as c', 'c.id', '=', 's.class_id')
            ->where('s.academic_year', (string) $selectedYear)->where('r.status', 'posted')->orderByDesc('r.id')->limit(5)
            ->get(['r.id', 'r.total', 'r.created_at', 's.academic_year', 's.student_name', 's.student_id', 'c.class_name'])
            ->map(fn ($p) => ['id' => $p->id, 'amount' => (float) $p->total, 'paid_at' => \Carbon\Carbon::parse($p->created_at)->toISOString(), 'academic_year' => $p->academic_year,
                'student_name' => $p->student_name, 'student_code' => $p->student_id ?? '—', 'class' => $p->class_name ?? '—'])
            ->toArray();

        // ============================================================
        // ✅ RECENT NOTICES — YEAR-BASED
        // ============================================================
        $recentNotices = [];
        $recentNotices = Notice::where('status', 'published')
            ->whereYear('notice_date', $selectedYear)
            ->orderByDesc('notice_date')
            ->limit(4)
            ->get()
            ->map(fn($n) => [
                'id'          => $n->id,
                'title'       => $n->title,
                'description' => $n->description,
                'notice_date' => optional($n->notice_date)->toDateString(),
            ])
            ->toArray();

        // ============================================================
        // ✅ UPCOMING EVENTS — YEAR-BASED
        // ============================================================
        $upcomingEvents = [];
        $upcomingEvents = WebsiteEvent::coming()->where('status', '!=', 'cancelled')
            ->whereYear('event_date', $selectedYear)
            ->orderBy('event_date')
            ->limit(4)
            ->get()
            ->map(fn($e) => [
                'id'          => $e->id,
                'title'       => $e->title,
                'event_date'  => optional($e->event_date)->toDateString(),
                'event_time'  => $e->event_time,
                'location'    => $e->location,
                'event_image' => $e->event_image,
            ])
            ->toArray();

        // ============================================================
        // ✅ TOP TEACHERS
        // ============================================================
        $topTeachers = [];
        $topTeachers = Employee::teachers()->with(['designation:id,name', 'subject:id,name'])
            ->orderByDesc('show_on_website')->orderBy('website_order')->orderBy('name_en')
            ->limit(4)
            ->get()
            ->map(fn ($t) => [
                'id'          => $t->id,
                'name'        => $t->name,
                'photo'       => $t->photo,
                'designation' => $t->designation?->name,
                'department'  => $t->subject?->name,
            ])
            ->toArray();

        // ============================================================
        // ✅ FEE STRUCTURE SUMMARY
        // ============================================================
        $feeSummary = DB::table('fee_amounts as a')->join('fee_heads as h', 'h.id', '=', 'a.fee_head_id')->where('a.academic_year', (string) $selectedYear)
            ->orderByClass('a.class_name')->orderBy('h.sort_order')->limit(5)->get(['a.id', 'a.amount', 'a.class_name', 'a.academic_year', 'h.name_en', 'h.frequency'])
            ->map(fn ($f) => ['id' => $f->id, 'fee_name' => "{$f->name_en} ({$f->class_name})", 'amount' => (float) $f->amount,
                'cycle' => \App\Models\Fees\Head::FREQUENCIES[$f->frequency] ?? $f->frequency, 'class_id' => null, 'academic_year' => $f->academic_year])
            ->toArray();

        // ============================================================
        // ✅ RECENT ACTIVITIES — YEAR-BASED
        // ============================================================
        $recentActivities = [];

        if (!empty($recentPayments[0])) {
            $p = $recentPayments[0];
            $recentActivities[] = [
                'type'     => 'payment',
                'title'    => 'New fee payment received',
                'subtitle' => $p['student_name'] . ' paid ৳' . number_format($p['amount'], 2),
                'time'     => $p['paid_at'] ? \Carbon\Carbon::parse($p['paid_at'])->diffForHumans() : '—',
            ];
        }

        if (!empty($recentNotices[0])) {
            $n = $recentNotices[0];
            $recentActivities[] = [
                'type'     => 'notice',
                'title'    => 'Notice published',
                'subtitle' => $n['title'],
                'time'     => $n['notice_date'] ? \Carbon\Carbon::parse($n['notice_date'])->diffForHumans() : '—',
            ];
        }
        $latestClass = SchoolClass::where('academic_year', (string) $selectedYear)
            ->orderByDesc('created_at')
            ->first();
        if ($latestClass) {
            $recentActivities[] = [
                'type'     => 'class',
                'title'    => 'New class added',
                'subtitle' => $latestClass->class_name
                    . ($latestClass->section ? ' (' . $latestClass->section . ')' : '')
                    . ' - ' . $latestClass->academic_year,
                'time'     => optional($latestClass->created_at)->diffForHumans() ?? '—',
            ];
        }
        $latestTeacher = Employee::where('kind', 'teacher')->whereYear('created_at', $selectedYear)
            ->orderByDesc('created_at')
            ->first();
        if ($latestTeacher) {
            $recentActivities[] = [
                'type'     => 'teacher',
                'title'    => 'Teacher added',
                'subtitle' => $latestTeacher->name,
                'time'     => optional($latestTeacher->created_at)->diffForHumans() ?? '—',
            ];
        }
        $latestStudent = Student::with('schoolClass:id,class_name')
            ->where('academic_year', (string) $selectedYear)
            ->orderByDesc('created_at')
            ->first();
        if ($latestStudent) {
            $recentActivities[] = [
                'type'     => 'student',
                'title'    => 'Student admitted',
                'subtitle' => $latestStudent->student_name . ' — Class ' . ($latestStudent->schoolClass?->class_name ?? '—'),
                'time'     => optional($latestStudent->created_at)->diffForHumans() ?? '—',
            ];
        }
        $latestEvent = WebsiteEvent::whereYear('event_date', $selectedYear)
            ->orderByDesc('created_at')
            ->first();
        if ($latestEvent) {
            $recentActivities[] = [
                'type'     => 'event',
                'title'    => 'Event scheduled',
                'subtitle' => $latestEvent->title,
                'time'     => optional($latestEvent->created_at)->diffForHumans() ?? '—',
            ];
        }

        $recentActivities = array_slice($recentActivities, 0, 5);

        // ============================================================
        // ✅ PASS / FAIL QUICK STATS
        // ============================================================
        // pass and fail of the latest exam of the year whose result has been processed
        $latestExam = DB::table('exam_results as r')->join('exams as e', 'e.id', '=', 'r.exam_id')
            ->where('e.academic_year', (string) $selectedYear)->orderByDesc('e.sort_order')->orderByDesc('e.id')->value('e.id');
        $outcome = $latestExam ? DB::table('exam_results')->where('exam_id', $latestExam)->groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status') : collect();
        $passCount = (int) ($outcome['Passed'] ?? 0);
        $failCount = (int) ($outcome['Failed'] ?? 0);

        // for the doughnuts: who the students are, and how today's attendance stands
        $genders = Student::query()->join('student_profiles as p', 'p.id', '=', 'students.profile_id')
            ->where('students.academic_year', (string) $selectedYear)->where('students.status', 'active')
            ->selectRaw('LOWER(p.gender) as g, COUNT(*) as n')->groupBy('g')->pluck('n', 'g');
        $male = (int) ($genders['male'] ?? 0);
        $female = (int) ($genders['female'] ?? 0);

        $marks = DB::table('attendance_records')->where('date', now('Asia/Dhaka')->toDateString())
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'genders'        => ['male' => $male, 'female' => $female, 'other' => max(0, $totalStudents - $male - $female)],
            'attendanceToday' => collect(['present', 'late', 'absent', 'leave'])->mapWithKeys(fn ($s) => [$s => (int) ($marks[$s] ?? 0)])->all(),
            'selectedYear'   => $selectedYear,
            'currentYear'    => $currentYear,
            'availableYears' => $availableYears,

            'stats' => [
                'totalStudents'      => $totalStudents,
                'totalTeachers'      => $totalTeachers,
                'totalClasses'       => $totalClasses,
                'totalUsers'         => $totalUsers,

                'activeClasses'      => $activeClasses,
                'studentsThisMonth'  => $studentsThisMonth,
                'teachersThisMonth'  => $teachersThisMonth,
                'paymentsToday'      => $paymentsToday,

                'totalFeesCollected' => $totalFeesCollected,
                'totalFeeStructures' => $totalFeeStructures,
                'feesThisYear'       => $feesThisYear,
                'currentYearFeeTotal' => $currentYearFeeTotal,

                // ✅ Discount + Net payable (monthly only)
                'totalDiscount'      => $totalDiscount,
                'netPayable'         => $netPayable,
                'discountedStudents' => $discountedStudents,

                'passCount'          => $passCount,
                'failCount'          => $failCount,
            ],

            'monthlyFees'       => $monthlyFees,
            'studentsByClass'   => $studentsByClass,
            'recentStudents'    => $recentStudents,
            'recentPayments'    => $recentPayments,
            'recentNotices'     => $recentNotices,
            'upcomingEvents'    => $upcomingEvents,
            'topTeachers'       => $topTeachers,
            'feeSummary'        => $feeSummary,
            'recentActivities'  => $recentActivities,
        ];
    }
}