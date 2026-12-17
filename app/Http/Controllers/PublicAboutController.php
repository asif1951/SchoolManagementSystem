<?php

namespace App\Http\Controllers;

use App\Models\AboutSection;
use App\Models\Hr\Employee;
use App\Support\Lists;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class PublicAboutController extends Controller
{
    public function index()
    {
        // ---------- About section (from website_abouts table) ----------
        $about = Cache::remember('website_about', 60, function () {
            return DB::table('website_abouts')->first();
        });

        // ---------- Website settings (logo, motto, established_year etc.) ----------
        $settings = null;
        $settings = DB::table('website_settings')->first();

        // ---------- Teachers preview (top 4 active) ----------
        $teachers = Cache::remember('about.teachers.v5', 60, fn () => Employee::website('teacher')->take(4)->values()->all());

        // ---------- Stats (same as Welcome) ----------
        $currentYear = (int) date('Y');

        $totalStudents = 0;
        $q = DB::table('students')->whereNull('deleted_at');
        $q->where('academic_year', (string) $currentYear);
        $q->where('status', 'active');
        $totalStudents = $q->count();

        $totalTeachers = Employee::teachers()->count();

        $totalClasses = 0;
        $q = DB::table('classes');
        $q->where('status', 'active');
        $q->where('academic_year', (string) $currentYear);
        $totalClasses = $q->distinct()->count('class_name');

        $establishedYear = 2009;
        if ($settings && !empty($settings->established_year)) {
            $establishedYear = (int) $settings->established_year;
        }
        $yearsOfExcellence = max(0, $currentYear - $establishedYear);

        return Inertia::render('PublicAbout', [
            'canLogin'    => \Route::has('login'),
            'canRegister' => \Route::has('register'),

            'about' => $about ? [
                'title'       => $about->about_title       ?? null,
                'subtitle'    => $about->about_subtitle    ?? null,
                'description' => $about->about_description ?? null,
                'image'       => $about->about_image       ?? null,
                'history'     => $about->school_history    ?? null,
                'mission'     => $about->mission           ?? null,
                'vision'      => $about->vision            ?? null,
                'core_values' => $about->core_values       ?? null,
            ] : null,

            'sections' => Lists::page(
                AboutSection::query()->where('published', true)->orderBy('position')->orderBy('id')->select(['id', 'title', 'body', 'photo']),
                6
            ),

            'teachers' => $teachers,

            'stats' => [
                'students'          => $totalStudents,
                'teachers'          => $totalTeachers,
                'classes'           => $totalClasses,
                'yearsOfExcellence' => $yearsOfExcellence,
            ],
        ]);
    }
}