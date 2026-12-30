<?php

use App\Http\Controllers\ClassesmanagementController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\CurriculumController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicAboutController;
use App\Http\Controllers\PublicContactController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SchoolClassController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudyGroupController;
use App\Http\Controllers\ClassSettingsController;
use App\Http\Controllers\StudentStatusController;
use App\Http\Controllers\StudentModule\ChangeRequestController;
use App\Http\Controllers\StudentModule\ImportController;
use App\Http\Controllers\PublicAdmissionController;
use App\Http\Controllers\PublicApplyController;
use App\Http\Controllers\StudentModule\AdmissionPaymentController;
use App\Http\Controllers\StudentModule\CertificateController;
use App\Http\Controllers\StudentModule\AdmissionFormController;
use App\Http\Controllers\StudentModule\OnlineAdmissionController;
use App\Http\Controllers\Routine\RoutineController;
use App\Http\Controllers\StudentModule\PhotoController;
use App\Http\Controllers\StudentModule\StudentReportController;
use App\Http\Controllers\StudentModule\StudentSubjectController;
use App\Http\Controllers\StudentModule\TransferController;
use App\Http\Controllers\StudentModule\PromotionController;
use App\Http\Controllers\StudentModule\StudentModuleController;
use App\Http\Controllers\StudentModule\TaskController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\SubjectTeacherController;
use App\Http\Controllers\StudentManagementController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WebsiteAboutController;
use App\Http\Controllers\WebsiteContactController;
use App\Http\Controllers\WebsiteEventController;
use App\Http\Controllers\WebsiteHeroController;
use App\Http\Controllers\WebsiteSettingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Access control
|--------------------------------------------------------------------------
| Every protected route lives inside one of the groups below, so a new route
| is protected by default simply by being placed in the right group:
|
|   auth     → must be logged in
|   verified → email verified
|   active   → account status must be "active" (suspended/inactive are logged out)
|   role:x   → role check (App\Http\Middleware\RoleMiddleware)
|
| Using controller actions (no closures) also makes `php artisan route:cache`
| possible in production.
*/

// ============================================================
// PUBLIC ROUTES
// ============================================================
// the public pages that follow the ENG / BNG switch for what the school wrote as well
Route::middleware('bangla')->group(function () {

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/teachers', [TeacherController::class, 'teachers'])->name('teachers');
Route::get('/teachers/{id}', [TeacherController::class, 'teacher'])->whereNumber('id')->name('teachers.show');
Route::get('/staff', [TeacherController::class, 'staff'])->name('staff');
Route::get('/staff/{id}', [TeacherController::class, 'staffMember'])->whereNumber('id')->name('staff.show');

Route::get('/notices', [\App\Http\Controllers\PublicNoticeController::class, 'index'])->name('notices');
Route::get('/notices/{notice}', [\App\Http\Controllers\PublicNoticeController::class, 'show'])->whereNumber('notice')->name('notices.show');

Route::get('/library', [\App\Http\Controllers\PublicLibraryController::class, 'index'])->name('library');

Route::get('/events-and-programs', [\App\Http\Controllers\PublicEventController::class, 'index'])->name('events');
Route::get('/upcoming-events', [\App\Http\Controllers\PublicEventController::class, 'upcoming'])->name('upcoming-events');

Route::get('/photo-gallery', [\App\Http\Controllers\PublicGalleryController::class, 'index'])->name('photo-gallery');
Route::get('/photo-gallery/{album}', [\App\Http\Controllers\PublicGalleryController::class, 'show'])->whereNumber('album')->name('photo-gallery.show');

Route::get('/achievements', [\App\Http\Controllers\PublicAchievementController::class, 'index'])->name('achievements');
Route::get('/achievements/{achievement}', [\App\Http\Controllers\PublicAchievementController::class, 'show'])->whereNumber('achievement')->name('achievements.show');

Route::controller(\App\Http\Controllers\Exams\PublicController::class)->group(function () {
    Route::get('/result', 'index')->name('result');
    Route::get('/academic-result', 'academic')->name('academic-result');
    Route::get('/class-test-result', 'classTests')->name('class-test-result');
    // asked by everyone at once when a result is published: no session and no CSRF token (nothing is changed); wrong
    // tries are counted in PublicResults, right ones never
    Route::withoutMiddleware(['web', 'bangla'])->group(function () {
        Route::post('/result/fetch', 'fetch')->name('result.fetch');
        Route::post('/academic-result/fetch', 'fetchAcademic')->name('academic-result.fetch');
        Route::post('/class-test-result/fetch', 'fetchClassTests')->name('class-test-result.fetch');
    });
});
Route::middleware('bangla')->controller(\App\Http\Controllers\PublicJobController::class)->group(function () {
    Route::get('/jobs', 'index')->name('jobs');
    Route::get('/jobs/{job}', 'show')->whereNumber('job')->name('jobs.show');
});
Route::get('/exam-routine', [\App\Http\Controllers\Exams\PublicRoutineController::class, 'index'])->middleware('bangla')->name('exam-routine');

Route::get('/contact', [PublicContactController::class, 'index'])->name('contact');
Route::post('/contact', [ContactMessageController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('contact.store');

Route::get('/about', [PublicAboutController::class, 'index'])->name('about');
Route::get('/honorable-chairman', [\App\Http\Controllers\LeaderMessageController::class, 'show'])->defaults('role', 'chairman')->name('chairman');
Route::get('/our-principal', [\App\Http\Controllers\LeaderMessageController::class, 'show'])->defaults('role', 'principal')->name('principal');
Route::get('/campus-tour', [\App\Http\Controllers\CampusTourController::class, 'show'])->name('campus-tour');
Route::get('/vision-mission', [\App\Http\Controllers\VisionMissionController::class, 'show'])->name('vision-mission');
Route::get('/history', [\App\Http\Controllers\SchoolHistoryController::class, 'show'])->name('history');
Route::get('/founders-and-donors', [\App\Http\Controllers\FounderDonorController::class, 'show'])->name('founders');
Route::get('/governing-body', [\App\Http\Controllers\GoverningMemberController::class, 'show'])->name('governing-body');
Route::get('/ex-governing-body', [\App\Http\Controllers\ExGoverningMemberController::class, 'show'])->name('ex-governing-body');
Route::get('/ex-principals', [\App\Http\Controllers\ExPrincipalController::class, 'show'])->name('ex-principals');
Route::get('/administrators', [\App\Http\Controllers\WebsiteAdministratorController::class, 'show'])->name('administrators');
Route::get('/{kind}', [\App\Http\Controllers\WebsiteDocumentController::class, 'show'])->whereIn('kind', array_keys(\App\Models\WebsiteDocument::KINDS))->name('information');
Route::controller(\App\Http\Controllers\PublicAcademicController::class)->group(function () {
    Route::get('/class-schedule', 'schedule')->name('class-schedule');
    Route::get('/academic-calendar', 'calendar')->name('academic-calendar');
    Route::get('/holiday-list', 'holidays')->name('holiday-list');
    Route::get('/syllabus', 'syllabus')->name('syllabus');
    Route::get('/former-teachers', 'formerTeachers')->name('former-teachers');
    Route::get('/tuition-fees', 'fees')->name('tuition-fees');
});
Route::get('/book-list', [\App\Http\Controllers\BookListController::class, 'show'])->name('book-list');
Route::get('/facilities/{kind}', [\App\Http\Controllers\FacilityController::class, 'show'])->whereIn('kind', array_keys(\App\Models\FacilityItem::KINDS))->name('facility');
Route::get('/why-study-here', [\App\Http\Controllers\StudyReasonController::class, 'show'])->name('why-study-here');

});

// QR verification page — unguessable token, rate limited, minimal data.
Route::get('/student/{token}/verify', [StudentController::class, 'verify'])
    ->middleware('throttle:30,1')
    ->where('token', '[0-9A-Za-z]{26}')
    ->name('students.verify');

// ============================================================
// ADMINISTRATION — each route asks for its own ability
// (admin has every ability; other roles get them from Roles & Permissions)
// ============================================================
// the public online admission form (no login): rate-limited, with a honeypot
Route::get('/apply', [PublicApplyController::class, 'show'])->middleware('bangla')->name('apply.show');
Route::post('/apply', [PublicApplyController::class, 'store'])->middleware('throttle:5,10')->name('apply.store');

// the admission form landing page: new admission, update of details, re-admission (approved by the office)
Route::get('/admission', [PublicAdmissionController::class, 'show'])->middleware('bangla')->name('admission.show');
Route::get('/admission/print', [PublicAdmissionController::class, 'print'])->middleware('throttle:30,1')->name('admission.print');
Route::post('/admission/verify', [PublicAdmissionController::class, 'verify'])->middleware('throttle:10,10')->name('admission.verify');
Route::post('/admission/forget', [PublicAdmissionController::class, 'forget'])->name('admission.forget');
Route::post('/admission', [PublicAdmissionController::class, 'store'])->middleware('throttle:5,10')->name('admission.store');

// the visitor counter: no session, since a ready-made page (ServePublicPage) gives none
Route::post('/visit', \App\Http\Controllers\VisitorController::class)->withoutMiddleware('web')->middleware('throttle:30,1')->name('visit');

// language of the interface (English / Bangla), kept in the session; also used by the public form
Route::post('/locale', function (\Illuminate\Http\Request $request) {
    $locale = $request->validate(['locale' => ['required', 'in:en,bn']])['locale'];
    $request->session()->put('locale', $locale);

    return back();
})->middleware('throttle:30,1')->name('locale');

// delivery receipts the SMS gateways post back; found only by the gateway's long random token
Route::match(['get', 'post'], '/sms/receipt/{token}', [\App\Http\Controllers\Sms\ReceiptController::class, 'store'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:600,1')->name('sms.receipt');

// Pay Fees Online: found by student ID and date of birth, like the result
Route::controller(\App\Http\Controllers\Fees\PublicPayController::class)->prefix('pay-fees')->group(function () {
    Route::get('/', 'index')->middleware('bangla')->name('pay-fees');
    Route::post('/dues', 'dues')->middleware('throttle:fee-lookup')->name('pay-fees.dues');
    Route::post('/pay', 'pay')->middleware('throttle:fee-lookup')->name('pay-fees.pay');
    Route::where(['token' => '[A-Za-z0-9]{40}'])->group(function () {
        Route::get('/status/{token}', 'status')->middleware('bangla')->name('pay-fees.status');
        Route::get('/status/{token}/check', 'check')->middleware('throttle:fee-status')->name('pay-fees.check');
        // called by the gateway from outside: no session, no CSRF token, no limit by address (all notices come from one)
        Route::match(['get', 'post'], '/return/{token}/{result}', 'returned')->whereIn('result', ['success', 'fail', 'cancel', 'ipn'])->withoutMiddleware('web')->name('pay-fees.return');
    });
});

// the online copy of a certificate: reached only by its long random address (also the QR code printed on it)
Route::get('/verify/certificate/{token}', [\App\Http\Controllers\Certificates\PublicController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('certificate.verify');

Route::middleware(['auth', 'verified', 'active'])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('can:dashboard.view')->name('dashboard');

    // Users
    Route::middleware('can:users.manage')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{id}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{id}', [UserController::class, 'destroy'])->name('users.destroy');
    });

    // Subject list (master data for classes and exams)
    Route::middleware('can:subjects.manage')->group(function () {
        Route::get('/subjects', [SubjectController::class, 'index'])->name('subjects.index');
        Route::post('/subjects', [SubjectController::class, 'store'])->name('subjects.store');
        Route::post('/subjects/bulk', [SubjectController::class, 'storeMany'])->name('subjects.store-many');
        Route::put('/subjects/{subject}', [SubjectController::class, 'update'])->name('subjects.update');
        Route::delete('/subjects/{subject}', [SubjectController::class, 'destroy'])->name('subjects.destroy');

        Route::get('/study-groups', [StudyGroupController::class, 'index'])->name('study-groups.index');
        Route::post('/study-groups', [StudyGroupController::class, 'store'])->name('study-groups.store');
        Route::put('/study-groups/{group}', [StudyGroupController::class, 'update'])->name('study-groups.update');
        Route::delete('/study-groups/{group}', [StudyGroupController::class, 'destroy'])->name('study-groups.destroy');

        Route::get('/curriculum', [CurriculumController::class, 'index'])->name('curriculum.index');
        Route::post('/curriculum', [CurriculumController::class, 'store'])->name('curriculum.store');
        Route::post('/curriculum/bulk', [CurriculumController::class, 'storeMany'])->name('curriculum.store-many');
        Route::post('/curriculum/apply', [CurriculumController::class, 'apply'])->name('curriculum.apply');
        Route::put('/curriculum/{row}', [CurriculumController::class, 'update'])->name('curriculum.update');
        Route::delete('/curriculum/{row}', [CurriculumController::class, 'destroy'])->name('curriculum.destroy');
    });

    // Roles & permissions
    Route::middleware('can:roles.manage')->group(function () {
        Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
        Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
    });

    // Website management
    Route::prefix('website-management')->name('website-management.')->middleware('can:website.manage')->group(function () {
        Route::get('/settings', [WebsiteSettingsController::class, 'edit'])->name('settings');
        Route::post('/settings', [WebsiteSettingsController::class, 'update'])->name('settings.update');

        Route::get('/home-page', [WebsiteHeroController::class, 'edit'])->name('home-page');
        Route::post('/home-page/slides', [WebsiteHeroController::class, 'saveSlides'])->name('home-page.slides.save');
        Route::post('/home-page/welcome-photo', [WebsiteHeroController::class, 'setWelcomePhoto'])->name('home-page.welcome.set');
        Route::delete('/home-page/welcome-photo', [WebsiteHeroController::class, 'removeWelcomePhoto'])->name('home-page.welcome.remove');

        // one menu item, two tabs: the main content and the extra sections of the About Us page
        Route::get('/about-us', [WebsiteAboutController::class, 'edit'])->name('about-us');
        Route::post('/about-us', [WebsiteAboutController::class, 'update'])->name('about-us.update');
        Route::get('/about-us/sections', [\App\Http\Controllers\AboutSectionController::class, 'index'])->name('about-us.sections');
        Route::post('/about-us/sections', [\App\Http\Controllers\AboutSectionController::class, 'store'])->name('about-us.sections.store');
        Route::post('/about-us/sections/{section}', [\App\Http\Controllers\AboutSectionController::class, 'update'])->name('about-us.sections.update');
        Route::delete('/about-us/sections/{section}', [\App\Http\Controllers\AboutSectionController::class, 'destroy'])->name('about-us.sections.destroy');

        Route::get('/history', [\App\Http\Controllers\SchoolHistoryController::class, 'edit'])->name('history');
        Route::post('/history', [\App\Http\Controllers\SchoolHistoryController::class, 'update'])->name('history.update');

        Route::get('/founders-and-donors', [\App\Http\Controllers\FounderDonorController::class, 'index'])->name('founders');
        Route::post('/founders-and-donors', [\App\Http\Controllers\FounderDonorController::class, 'store'])->name('founders.store');
        Route::post('/founders-and-donors/{person}', [\App\Http\Controllers\FounderDonorController::class, 'update'])->whereNumber('person')->name('founders.update');
        Route::delete('/founders-and-donors/{person}', [\App\Http\Controllers\FounderDonorController::class, 'destroy'])->whereNumber('person')->name('founders.destroy');

        foreach (['ex-governing-body' => \App\Http\Controllers\ExGoverningMemberController::class, 'ex-principals' => \App\Http\Controllers\ExPrincipalController::class, 'administrators' => \App\Http\Controllers\WebsiteAdministratorController::class] as $list => $controller) {
            Route::get("/{$list}", [$controller, 'index'])->name($list);
            Route::post("/{$list}", [$controller, 'store'])->name("{$list}.store");
            Route::post("/{$list}/{person}", [$controller, 'update'])->whereNumber('person')->name("{$list}.update");
            Route::delete("/{$list}/{person}", [$controller, 'destroy'])->whereNumber('person')->name("{$list}.destroy");
        }

        Route::redirect('/facilities', '/website-management/facilities/playground');
        Route::controller(\App\Http\Controllers\FacilityController::class)->prefix('facilities/{kind}')->whereIn('kind', array_keys(\App\Models\FacilityItem::KINDS))->group(function () {
            Route::get('/', 'index')->name('facilities');
            Route::post('/', 'store')->name('facilities.store');
            Route::post('/{item}', 'update')->whereNumber('item')->name('facilities.update');
            Route::delete('/{item}', 'destroy')->whereNumber('item')->name('facilities.destroy');
        });

        Route::redirect('/admission-pages', '/website-management/admission-pages/how-to-apply');
        Route::controller(\App\Http\Controllers\WebsiteDocumentController::class)->prefix('admission-pages/{kind}')->whereIn('kind', array_keys(\App\Models\WebsiteDocument::ADMISSION))->group(function () {
            Route::get('/', 'index')->name('admission-pages');
            Route::post('/', 'store')->name('admission-pages.store');
            Route::post('/{letter}', 'update')->whereNumber('letter')->name('admission-pages.update');
            Route::delete('/{letter}', 'destroy')->whereNumber('letter')->name('admission-pages.destroy');
        });

        Route::redirect('/academic-pages', '/website-management/academic-pages/academic-rules');
        Route::controller(\App\Http\Controllers\WebsiteDocumentController::class)->prefix('academic-pages/{kind}')->whereIn('kind', array_keys(\App\Models\WebsiteDocument::ACADEMIC))->group(function () {
            Route::get('/', 'index')->name('academic-pages');
            Route::post('/', 'store')->name('academic-pages.store');
            Route::post('/{letter}', 'update')->whereNumber('letter')->name('academic-pages.update');
            Route::delete('/{letter}', 'destroy')->whereNumber('letter')->name('academic-pages.destroy');
        });

        Route::redirect('/result-pages', '/website-management/result-pages/board-exam-result');
        Route::controller(\App\Http\Controllers\WebsiteDocumentController::class)->prefix('result-pages/{kind}')->whereIn('kind', array_keys(\App\Models\WebsiteDocument::RESULT))->group(function () {
            Route::get('/', 'index')->name('result-pages');
            Route::post('/', 'store')->name('result-pages.store');
            Route::post('/{letter}', 'update')->whereNumber('letter')->name('result-pages.update');
            Route::delete('/{letter}', 'destroy')->whereNumber('letter')->name('result-pages.destroy');
        });

        Route::redirect('/student-pages','/website-management/student-pages/mobile-banking');
        Route::controller(\App\Http\Controllers\WebsiteDocumentController::class)->prefix('student-pages/{kind}')->whereIn('kind', array_keys(\App\Models\WebsiteDocument::STUDENT))->group(function () {
            Route::get('/', 'index')->name('student-pages');
            Route::post('/', 'store')->name('student-pages.store');
            Route::post('/{letter}', 'update')->whereNumber('letter')->name('student-pages.update');
            Route::delete('/{letter}', 'destroy')->whereNumber('letter')->name('student-pages.destroy');
        });

        Route::controller(\App\Http\Controllers\BookListController::class)->prefix('book-list')->group(function () {
            Route::get('/', 'index')->name('book-list');
            Route::post('/', 'store')->name('book-list.store');
            Route::put('/{book}', 'update')->whereNumber('book')->name('book-list.update');
            Route::delete('/{book}', 'destroy')->whereNumber('book')->name('book-list.destroy');
        });

        Route::redirect('/information', '/website-management/information/teaching-permission');
        Route::controller(\App\Http\Controllers\WebsiteDocumentController::class)->prefix('information/{kind}')->whereIn('kind', array_keys(\App\Models\WebsiteDocument::INFORMATION))->group(function () {
            Route::get('/', 'index')->name('information');
            Route::post('/', 'store')->name('information.store');
            Route::post('/{letter}', 'update')->whereNumber('letter')->name('information.update');
            Route::delete('/{letter}', 'destroy')->whereNumber('letter')->name('information.destroy');
        });

        Route::controller(\App\Http\Controllers\JobCircularController::class)->group(function () {
            Route::get('/job-circulars', 'index')->name('jobs');
            Route::post('/job-circulars', 'store')->name('jobs.store');
            Route::post('/job-circulars/{job}', 'update')->whereNumber('job')->name('jobs.update');
            Route::delete('/job-circulars/{job}', 'destroy')->whereNumber('job')->name('jobs.destroy');
        });

        Route::get('/governing-body', [\App\Http\Controllers\GoverningMemberController::class, 'index'])->name('governing-body');
        Route::post('/governing-body', [\App\Http\Controllers\GoverningMemberController::class, 'store'])->name('governing-body.store');
        Route::post('/governing-body/{person}', [\App\Http\Controllers\GoverningMemberController::class, 'update'])->whereNumber('person')->name('governing-body.update');
        Route::delete('/governing-body/{person}', [\App\Http\Controllers\GoverningMemberController::class, 'destroy'])->whereNumber('person')->name('governing-body.destroy');

        Route::get('/vision-mission', [\App\Http\Controllers\VisionMissionController::class, 'edit'])->name('vision-mission');
        Route::post('/vision-mission', [\App\Http\Controllers\VisionMissionController::class, 'update'])->name('vision-mission.update');

        Route::get('/campus-tour', [\App\Http\Controllers\CampusTourController::class, 'index'])->name('campus-tour');
        Route::post('/campus-tour', [\App\Http\Controllers\CampusTourController::class, 'store'])->name('campus-tour.store');
        Route::post('/campus-tour/{place}', [\App\Http\Controllers\CampusTourController::class, 'update'])->name('campus-tour.update');
        Route::delete('/campus-tour/{place}', [\App\Http\Controllers\CampusTourController::class, 'destroy'])->name('campus-tour.destroy');

        Route::get('/translations', [\App\Http\Controllers\TranslationController::class, 'index'])->name('translations');
        Route::get('/translations/pending', [\App\Http\Controllers\TranslationController::class, 'pending'])->middleware('throttle:60,1')->name('translations.pending');
        Route::post('/translations/fill', [\App\Http\Controllers\TranslationController::class, 'fill'])->middleware('throttle:60,1')->name('translations.fill');
        Route::post('/translations/run', [\App\Http\Controllers\TranslationController::class, 'run'])->middleware('throttle:10,1')->name('translations.run');
        Route::put('/translations/{translation}', [\App\Http\Controllers\TranslationController::class, 'update'])->name('translations.update');
        Route::delete('/translations/{translation}', [\App\Http\Controllers\TranslationController::class, 'reset'])->middleware('throttle:30,1')->name('translations.reset');

        Route::get('/chairman', [\App\Http\Controllers\LeaderMessageController::class, 'edit'])->defaults('role', 'chairman')->name('chairman');
        Route::post('/chairman', [\App\Http\Controllers\LeaderMessageController::class, 'update'])->defaults('role', 'chairman')->name('chairman.update');
        Route::get('/why-study-here', [\App\Http\Controllers\StudyReasonController::class, 'edit'])->name('why-study-here');
        Route::post('/why-study-here', [\App\Http\Controllers\StudyReasonController::class, 'update'])->name('why-study-here.update');
        Route::get('/principal',[\App\Http\Controllers\LeaderMessageController::class, 'edit'])->defaults('role', 'principal')->name('principal');
        Route::post('/principal', [\App\Http\Controllers\LeaderMessageController::class, 'update'])->defaults('role', 'principal')->name('principal.update');

        Route::get('/events', [WebsiteEventController::class, 'index'])->name('events');
        Route::get('/upcoming-events', [WebsiteEventController::class, 'upcoming'])->name('upcoming-events');
        Route::post('/events', [WebsiteEventController::class, 'store'])->name('events.store');
        Route::post('/events/{event}', [WebsiteEventController::class, 'update'])->name('events.update');
        Route::delete('/events/{event}', [WebsiteEventController::class, 'destroy'])->name('events.destroy');

        Route::get('/achievements', [\App\Http\Controllers\AchievementController::class, 'index'])->name('achievements');
        Route::post('/achievements', [\App\Http\Controllers\AchievementController::class, 'store'])->name('achievements.store');
        Route::post('/achievements/{achievement}', [\App\Http\Controllers\AchievementController::class, 'update'])->name('achievements.update');
        Route::delete('/achievements/{achievement}', [\App\Http\Controllers\AchievementController::class, 'destroy'])->name('achievements.destroy');

        Route::get('/contact-info', [WebsiteContactController::class, 'edit'])->name('contact-info');
        Route::post('/contact-info', [WebsiteContactController::class, 'update'])->name('contact-info.update');

        Route::get('/messages', [ContactMessageController::class, 'index'])->name('messages');
        Route::post('/messages/{message}/read', [ContactMessageController::class, 'markRead'])->name('messages.mark-read');
        Route::post('/messages/{message}/unread', [ContactMessageController::class, 'markUnread'])->name('messages.mark-unread');
        Route::post('/messages/{message}/reply', [ContactMessageController::class, 'reply'])->name('messages.reply');
        Route::delete('/messages/{message}', [ContactMessageController::class, 'destroy'])->name('messages.destroy');

        Route::get('/notices', [NoticeController::class, 'index'])->name('notices');
        Route::post('/notices', [NoticeController::class, 'store'])->name('notices.store');
        Route::post('/notices/{notice}', [NoticeController::class, 'update'])->name('notices.update');
        Route::delete('/notices/{notice}', [NoticeController::class, 'destroy'])->name('notices.destroy');
        Route::post('/notices/{notice}/toggle-featured', [NoticeController::class, 'toggleFeatured'])->name('notices.toggle-featured');


        Route::inertia('/gallery', 'WebsiteManagement/Gallery')->name('gallery');
    });

    // Events (staff view)
    Route::get('/events', [WebsiteEventController::class, 'index'])->middleware('can:website.manage')->name('website.events.index');

    // Gallery
    Route::middleware('can:gallery.manage')->group(function () {
        Route::get('/gallery', [GalleryController::class, 'index'])->name('galleries.index');
        Route::post('/gallery', [GalleryController::class, 'store'])->name('galleries.store');
        Route::put('/gallery/{gallery}', [GalleryController::class, 'update'])->name('galleries.update');
        Route::delete('/gallery/{gallery}', [GalleryController::class, 'destroy'])->name('galleries.destroy');
        Route::get('/gallery-albums/{album}/photos', [GalleryController::class, 'albumPhotos'])->whereNumber('album')->name('galleries.albums.photos');
        Route::delete('/gallery-albums/{album}/photos', [GalleryController::class, 'removePhotos'])->whereNumber('album')->name('galleries.albums.photos.remove');
        Route::put('/gallery-albums/{album}', [GalleryController::class, 'renameAlbum'])->whereNumber('album')->name('galleries.albums.update');
        Route::delete('/gallery-albums/{album}', [GalleryController::class, 'destroyAlbum'])->whereNumber('album')->name('galleries.albums.destroy');
    });

    // ========================================================
    // CLASSES
    // ========================================================
    Route::middleware('can:classes.manage')->group(function () {
        Route::get('/class-settings', [ClassSettingsController::class, 'index'])->name('class-settings.index');
        Route::post('/class-settings/{kind}', [ClassSettingsController::class, 'store'])->whereIn('kind', ['shifts', 'mediums'])->name('class-settings.store');
        Route::put('/class-settings/{kind}/{id}', [ClassSettingsController::class, 'update'])->whereIn('kind', ['shifts', 'mediums'])->name('class-settings.update');
        Route::delete('/class-settings/{kind}/{id}', [ClassSettingsController::class, 'destroy'])->whereIn('kind', ['shifts', 'mediums'])->name('class-settings.destroy');
        Route::get('/classes/create', [SchoolClassController::class, 'create'])->name('classes.create');
        Route::post('/classes', [SchoolClassController::class, 'store'])->name('classes.store');
        Route::get('/classes/{class}/edit', [SchoolClassController::class, 'edit'])->name('classes.edit');
        Route::put('/classes/{class}', [SchoolClassController::class, 'update'])->name('classes.update');
        Route::delete('/classes/{class}', [SchoolClassController::class, 'destroy'])->name('classes.destroy');

        Route::post('/classesmanagement', [ClassesmanagementController::class, 'store'])->name('classesmanagement.store');
        Route::put('/classesmanagement/{class}', [ClassesmanagementController::class, 'update'])->name('classesmanagement.update');
        Route::delete('/classesmanagement/{class}', [ClassesmanagementController::class, 'destroy'])->name('classesmanagement.destroy');

        // Subject teachers (who teaches what, per class and year)
        Route::get('/subject-teachers', [SubjectTeacherController::class, 'index'])->name('subject-teachers.index');
        Route::post('/subject-teachers', [SubjectTeacherController::class, 'assign'])->name('subject-teachers.assign');
        Route::get('/subject-teachers/{class}/history', [SubjectTeacherController::class, 'history'])->name('subject-teachers.history');
    });

    Route::middleware('can:classes.view')->group(function () {
        Route::get('/classes', [SchoolClassController::class, 'index'])->name('classes.index');
        Route::get('/classes/{class}', [SchoolClassController::class, 'show'])->name('classes.show');
        Route::get('/classesmanagement', [ClassesmanagementController::class, 'index'])->name('classesmanagement.index');
    });

    // ATTENDANCE (take, records, register, leave, reports, printing, settings)
    require __DIR__ . '/attendance.php';

    // HR (teachers, staff, training, committees)
    require __DIR__ . '/hr.php';

    // ACCOUNTS (ledger setup; further sections add fees, payroll, vouchers …)
    require __DIR__ . '/accounts.php';

    require __DIR__ . '/fees.php';
    require __DIR__ . '/payroll.php';

    // ID CARDS (designs, issuing, printing, history)
    require __DIR__ . '/idcards.php';
    require __DIR__ . '/certificates.php';
    require __DIR__ . '/library.php';
    require __DIR__ . '/sms.php';

    // EXAM MODULE (exam setup, admit cards, seat plan, marks, results)
    require __DIR__ . '/exams.php';

    // CLASS TESTS (made and marked by the subject teacher)
    require __DIR__ . '/class_tests.php';

    // HOMEWORK (given day by day from the routine)
    require __DIR__ . '/homework.php';

    // ACADEMIC CALENDAR (who may do what is checked in the controller)
    Route::prefix('calendar')->name('calendar.')->controller(\App\Http\Controllers\CalendarController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/upcoming', 'upcoming')->name('upcoming');
        Route::get('/print', 'print')->middleware('throttle:30,1')->name('print');
        Route::post('/events', 'store')->name('events.store');
        Route::put('/events/{event}', 'update')->name('events.update');
        Route::delete('/events/{event}', 'destroy')->name('events.destroy');
        Route::post('/events/{event}/move', 'move')->name('events.move');
        Route::post('/events/{event}/confirm', 'confirm')->name('events.confirm');
        Route::post('/bulk/preview', 'bulkPreview')->middleware('throttle:30,1')->name('bulk.preview');
        Route::post('/bulk', 'bulkStore')->middleware('throttle:20,1')->name('bulk.store');
        Route::get('/bulk/template', 'template')->name('bulk.template');
        Route::post('/copy/preview', 'copyPreview')->middleware('throttle:30,1')->name('copy.preview');
        Route::post('/copy', 'copyStore')->middleware('throttle:10,1')->name('copy.store');
        Route::post('/closure', 'closeSchool')->middleware('throttle:20,1')->name('closure');
        Route::put('/off-days', 'offDays')->name('off-days');
    });

    // TEACHING PLAN (syllabus, yearly plans, daily log, progress)
    require __DIR__ . '/teaching.php';

    // ========================================================
    // ROUTINE (class timetables)
    // ========================================================
    Route::prefix('routine')->name('routine.')->group(function () {
        Route::get('/', [RoutineController::class, 'index'])->name('index');
        Route::get('/periods', [RoutineController::class, 'periods'])->name('periods');
        Route::put('/periods', [RoutineController::class, 'savePeriods'])->name('periods.save');
        Route::delete('/periods/shifts/{shift}', [RoutineController::class, 'resetPeriods'])->whereNumber('shift')->name('periods.reset');
        Route::put('/days', [RoutineController::class, 'saveDays'])->name('days.save');
        Route::get('/teachers', [RoutineController::class, 'teachers'])->name('teachers');
        Route::get('/teachers/{teacher}/print', [RoutineController::class, 'printTeacher'])->whereNumber('teacher')->name('teachers.print');

        // the routine by date, and the off days that change it (filtering and paging on the server)
        Route::get('/daily', [\App\Http\Controllers\Routine\RoutineDayController::class, 'daily'])->name('daily');
        Route::get('/daily/print', [\App\Http\Controllers\Routine\RoutineDayController::class, 'dailyPrint'])->middleware('throttle:30,1')->name('daily.print');
        Route::get('/off-days', [\App\Http\Controllers\Routine\RoutineDayController::class, 'offDays'])->name('off-days');
        Route::put('/off-days/weekly', [\App\Http\Controllers\Routine\RoutineDayController::class, 'saveWeekly'])->name('off-days.weekly');
        Route::post('/off-days', [\App\Http\Controllers\Routine\RoutineDayController::class, 'store'])->middleware('throttle:60,1')->name('off-days.store');
        Route::put('/off-days/{event}', [\App\Http\Controllers\Routine\RoutineDayController::class, 'update'])->whereNumber('event')->name('off-days.update');
        Route::delete('/off-days/{event}', [\App\Http\Controllers\Routine\RoutineDayController::class, 'destroy'])->whereNumber('event')->name('off-days.destroy');

        Route::get('/classes/{class}', [RoutineController::class, 'editor'])->whereNumber('class')->name('editor');
        Route::get('/classes/{class}/print', [RoutineController::class, 'print'])->whereNumber('class')->name('print');
        Route::put('/classes/{class}/cell', [RoutineController::class, 'cell'])->whereNumber('class')->middleware('throttle:240,1')->name('cell');
        Route::put('/classes/{class}/cells', [RoutineController::class, 'cells'])->whereNumber('class')->name('cells');
        Route::post('/classes/{class}/copy-day', [RoutineController::class, 'copyDay'])->whereNumber('class')->name('copy-day');
        Route::post('/classes/{class}/copy-from', [RoutineController::class, 'copyFrom'])->whereNumber('class')->name('copy-from');
        Route::delete('/classes/{class}/cells', [RoutineController::class, 'clear'])->whereNumber('class')->name('clear');
        Route::put('/classes/{class}/periods', [RoutineController::class, 'saveClassPeriods'])->whereNumber('class')->name('class-periods.save');
        Route::delete('/classes/{class}/periods', [RoutineController::class, 'resetClassPeriods'])->whereNumber('class')->name('class-periods.reset');
        Route::put('/classes/{class}/plan', [RoutineController::class, 'savePlan'])->whereNumber('class')->name('plan.save');
        Route::post('/classes/{class}/auto', [RoutineController::class, 'autoPreview'])->whereNumber('class')->middleware('throttle:60,1')->name('auto.preview');
        Route::post('/classes/{class}/auto/apply', [RoutineController::class, 'autoApply'])->whereNumber('class')->middleware('throttle:30,1')->name('auto.apply');
        Route::post('/classes/{class}/publish', [RoutineController::class, 'publish'])->whereNumber('class')->name('publish');
        Route::delete('/classes/{class}/publish', [RoutineController::class, 'unpublish'])->whereNumber('class')->name('unpublish');
    });

    // ========================================================
    // STUDENTS
    // ========================================================
    Route::middleware('can:students.create')->group(function () {
        Route::get('/students/create', fn () => redirect()->route('sm.students.create'))->name('students.create');
        Route::get('/students/generate-id', [StudentController::class, 'generateId'])->name('students.generate-id');
        Route::post('/students', [StudentController::class, 'store'])->name('students.store');
    });

    Route::middleware('can:students.view')->group(function () {
        Route::get('/students', fn () => redirect()->route('sm.students.index'))->name('students.index');
        Route::get('/students/{student}', fn (\App\Models\Student $student) => redirect()->route('sm.students.show', $student->profile_id))->whereNumber('student')->name('students.show');
        Route::get('/studentmanagement', fn () => redirect()->route('sm.students.index'))->name('studentmanagement');
    });

    Route::middleware('can:students.edit')->group(function () {
        Route::get('/students/{student}/edit', fn (\App\Models\Student $student) => redirect()->route('sm.students.edit', $student->profile_id))->whereNumber('student')->name('students.edit');
        Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
        Route::put('/studentmanagement/{student}', [StudentManagementController::class, 'update'])->name('studentmanagement.update');
        Route::post('/studentmanagement/{student}', [StudentManagementController::class, 'update'])->name('studentmanagement.update.post');
        Route::post('/students/{student}/status', [StudentStatusController::class, 'update'])->name('students.status');
    });

    Route::middleware('can:students.delete')->group(function () {
        Route::delete('/students/{student}', [StudentController::class, 'destroy'])->name('students.destroy');
        Route::delete('/studentmanagement/{student}', [StudentManagementController::class, 'destroy'])->name('studentmanagement.destroy');
    });

    // ========================================================
    // STUDENT MODULE  (/student-module/…)
    // Every sensitive rule is enforced in App\Services\StudentRegistry and by the can: permission of each route.
    // ========================================================
    Route::prefix('student-module')->name('sm.')->group(function () {
        // the two entry forms (declared before /students/{profile} so "create" and "quick" are not read as ids)
        Route::middleware('can:students.create')->group(function () {
            Route::get('/students/create', [StudentModuleController::class, 'create'])->name('students.create');
            Route::post('/students', [StudentModuleController::class, 'store'])->name('students.store');
            Route::get('/students/quick', [StudentModuleController::class, 'quick'])->name('students.quick');
            Route::post('/students/quick', [StudentModuleController::class, 'quickStore'])->name('students.quick.store');
        });

        // the admission form at the office (each action checks its own ability: create, edit, online_admission)
        Route::prefix('admission-form')->name('admission-form.')->middleware('can:students.view')->group(function () {
            Route::get('/', [AdmissionFormController::class, 'show'])->name('show');
            Route::get('/find', [AdmissionFormController::class, 'find'])->middleware('throttle:120,1')->name('find');
            Route::get('/print', [AdmissionFormController::class, 'print'])->middleware('throttle:60,1')->name('print');
            Route::post('/', [AdmissionFormController::class, 'store'])->name('store');
            Route::put('/settings', [AdmissionFormController::class, 'saveSettings'])->name('settings');
        });

        Route::middleware('can:students.view')->group(function () {
            Route::get('/students', [StudentModuleController::class, 'index'])->name('students.index');
            Route::get('/students/{profile}', [StudentModuleController::class, 'show'])->whereNumber('profile')->name('students.show');
        });

        Route::middleware('can:students.edit')->group(function () {
            Route::get('/students/{profile}/edit', [StudentModuleController::class, 'edit'])->whereNumber('profile')->name('students.edit');
            Route::put('/students/{profile}', [StudentModuleController::class, 'update'])->whereNumber('profile')->name('students.update');
        });

        Route::delete('/students/{profile}', [StudentModuleController::class, 'destroy'])->whereNumber('profile')->middleware('can:students.delete')->name('students.destroy');

        // finished exports: the status page and the file
        Route::get('/exports/{task}', [TaskController::class, 'export'])->whereNumber('task')->name('exports.show');
        Route::get('/tasks/{task}/download', [TaskController::class, 'download'])->whereNumber('task')->name('tasks.download');

        // admission payments, receipts, dues
        Route::middleware('can:students.admission_payments')->prefix('admission-payments')->name('admission-payments.')->group(function () {
            Route::get('/', [AdmissionPaymentController::class, 'index'])->name('index');
            Route::get('/find', [AdmissionPaymentController::class, 'find'])->name('find');
            Route::get('/export', [AdmissionPaymentController::class, 'export'])->name('export');
            Route::post('/fees', [AdmissionPaymentController::class, 'saveFees'])->name('fees');
            Route::post('/', [AdmissionPaymentController::class, 'store'])->middleware('throttle:60,1')->name('store');
            Route::post('/{payment}/void', [AdmissionPaymentController::class, 'void'])->whereNumber('payment')->name('void');
            Route::get('/{payment}/receipt', [AdmissionPaymentController::class, 'receipt'])->whereNumber('payment')->name('receipt');
        });

        // certificate register (issuing needs its own permission, checked in the controller)
        Route::middleware('can:students.view_certificates')->prefix('certificates')->name('certificates.')->group(function () {
            Route::get('/', [CertificateController::class, 'index'])->name('index');
            Route::post('/', [CertificateController::class, 'store'])->name('store');
            Route::post('/{certificate}/void', [CertificateController::class, 'void'])->whereNumber('certificate')->name('void');
            Route::get('/{certificate}/print', [CertificateController::class, 'print'])->whereNumber('certificate')->name('print');
        });

        // transfers: each step's permission is enforced in TransferService
        Route::prefix('transfers')->name('transfers.')->group(function () {
            Route::get('/', [TransferController::class, 'index'])->name('index');
            Route::post('/', [TransferController::class, 'store'])->name('store');
            Route::post('/{transfer}/recheck', [TransferController::class, 'recheck'])->whereNumber('transfer')->name('recheck');
            Route::post('/{transfer}/approve', [TransferController::class, 'approve'])->whereNumber('transfer')->name('approve');
            Route::post('/{transfer}/reject', [TransferController::class, 'reject'])->whereNumber('transfer')->name('reject');
            Route::post('/{transfer}/cancel', [TransferController::class, 'cancel'])->whereNumber('transfer')->name('cancel');
        });
        Route::post('/students/{profile}/reinstate', [TransferController::class, 'reinstate'])->whereNumber('profile')->name('students.reinstate');

        // student subjects (class-scoped permission checked in the service)
        Route::get('/subjects', [StudentSubjectController::class, 'index'])->name('subjects.index');
        Route::put('/subjects/students/{student}', [StudentSubjectController::class, 'update'])->whereNumber('student')->name('subjects.update');
        Route::post('/subjects/classes/{class}/bulk', [StudentSubjectController::class, 'bulk'])->whereNumber('class')->name('subjects.bulk');

        // student report and statistics
        Route::middleware('can:students.reports')->group(function () {
            Route::get('/reports', [StudentReportController::class, 'index'])->name('reports.index');
            Route::get('/reports/print', [StudentReportController::class, 'print'])->name('reports.print');
            Route::get('/reports/export', [StudentReportController::class, 'export'])->middleware('throttle:20,1')->name('reports.export');
            Route::get('/statistics', [StudentReportController::class, 'statistics'])->name('statistics.index');
            Route::get('/statistics/print', [StudentReportController::class, 'statisticsPrint'])->name('statistics.print');
        });

        // online applications
        Route::middleware('can:students.online_admission')->prefix('online-admissions')->name('online-admissions.')->group(function () {
            Route::get('/', [OnlineAdmissionController::class, 'index'])->name('index');
            Route::post('/{application}/approve', [OnlineAdmissionController::class, 'approve'])->whereNumber('application')->name('approve');
            Route::post('/{application}/reject', [OnlineAdmissionController::class, 'reject'])->whereNumber('application')->name('reject');
        });

        // promotion to the next session: automatic (preview, then confirm) and manual (student by student)
        Route::middleware('can:students.promote_students')->prefix('promotion')->name('promotion.')->group(function () {
            Route::get('/auto', [PromotionController::class, 'auto'])->name('auto');
            Route::post('/auto/prepare', [PromotionController::class, 'prepare'])->name('prepare');
            Route::post('/auto', [PromotionController::class, 'run'])->name('run');
            Route::get('/manual', [PromotionController::class, 'manual'])->name('manual');
            Route::post('/manual', [PromotionController::class, 'applyManual'])->name('manual.apply');
        });

        // import from Excel / CSV: upload → preview → confirm. Needs its own permission; the upload is rate-limited
        Route::middleware('can:students.import_students')->prefix('import')->name('import.')->group(function () {
            Route::get('/', [ImportController::class, 'index'])->name('index');
            Route::get('/template', [ImportController::class, 'template'])->name('template');
            Route::post('/', [ImportController::class, 'upload'])->middleware('throttle:10,1')->name('upload');
            Route::get('/{import}', [ImportController::class, 'show'])->whereNumber('import')->name('show');
            Route::post('/{import}/confirm', [ImportController::class, 'confirm'])->whereNumber('import')->name('confirm');
            Route::post('/{import}/cancel', [ImportController::class, 'cancel'])->whereNumber('import')->name('cancel');
            Route::get('/{import}/report', [ImportController::class, 'report'])->whereNumber('import')->name('report');
        });

        // photos (single and bulk); the upload routes are rate-limited
        Route::middleware('can:students.manage_images')->group(function () {
            Route::get('/images', [PhotoController::class, 'index'])->name('images.index');
            Route::get('/images/find', [PhotoController::class, 'find'])->name('images.find');
            Route::post('/images/bulk', [PhotoController::class, 'storeBulk'])->middleware('throttle:20,1')->name('images.bulk');
            Route::post('/images/{profile}', [PhotoController::class, 'storeOne'])->whereNumber('profile')->middleware('throttle:60,1')->name('images.store');
        });

        // progress and the report of a background task (only its owner, or someone who manages users, may read it)
        Route::get('/tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
        Route::get('/tasks/{task}/report', [TaskController::class, 'report'])->name('tasks.report');

        // change requests: who may see the page and who may decide is checked in the controller / service
        Route::get('/change-requests', [ChangeRequestController::class, 'index'])->name('change-requests.index');
        Route::post('/change-requests/{changeRequest}/approve', [ChangeRequestController::class, 'approve'])->name('change-requests.approve');
        Route::post('/change-requests/{changeRequest}/reject', [ChangeRequestController::class, 'reject'])->name('change-requests.reject');
    });

    // ========================================================
    // FEES & FINANCE
    // ========================================================
    // the earlier fee addresses
    Route::redirect('/fees/create', '/fees/setup')->name('fees.create');
});

// ============================================================
// ANY LOGGED-IN USER
// ============================================================
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// what the QR code on a money receipt opens
Route::get('/verify/receipt/{code}', [\App\Http\Controllers\Fees\ReceiptController::class, 'verify'])->middleware('throttle:30,1')->name('receipt.verify');

require __DIR__.'/auth.php';
