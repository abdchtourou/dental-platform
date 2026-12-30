<?php

use App\Http\Controllers\Api\Admin\AcademicYearController;
use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\App\AcademicYearController as AppAcademicYearController;
use App\Http\Controllers\Api\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Api\Admin\BatchController;
use App\Http\Controllers\Api\Admin\CardController;
use App\Http\Controllers\Api\Admin\CardTierController;
use App\Http\Controllers\Api\Admin\CourseController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\MfaController;
use App\Http\Controllers\Api\Admin\MonitoringController;
use App\Http\Controllers\Api\Admin\OfficeController;
use App\Http\Controllers\Api\Admin\PatientController;
use App\Http\Controllers\Api\Admin\StudentController;
use App\Http\Controllers\Api\Admin\TaskImageController;
use App\Http\Controllers\Api\Admin\TermController;
use App\Http\Controllers\Api\Admin\UniversityController;
use App\Http\Controllers\Api\Admin\VerificationController;
use App\Http\Controllers\Api\App\ActivationController;
use App\Http\Controllers\Api\App\BookingController as StudentBookingController;
use App\Http\Controllers\Api\App\FreeCourseController;
use App\Http\Controllers\Api\App\Patient\BookingController as PatientBookingController;
use App\Http\Controllers\Api\App\Patient\WaitlistController as PatientWaitlistController;
use App\Http\Controllers\Api\Admin\ContactController;
use App\Http\Controllers\Api\App\Patient\DoctorController as PatientDoctorController;
use App\Http\Controllers\Api\App\Patient\ProfileController as PatientProfileController;
use App\Http\Controllers\Api\App\SubscriptionController;
use App\Http\Controllers\Api\App\TaskController;
use App\Http\Controllers\Api\App\UniversityController as AppUniversityController;
use App\Http\Controllers\Api\App\VerificationController as AppVerificationController;
use App\Http\Controllers\Api\Patient\AuthController as PatientAuthController;
use App\Http\Controllers\Api\Student\AuthController as StudentAuthController;
use App\Http\Controllers\Api\Auth\MeController;
use App\Http\Controllers\Api\Auth\SessionController;
use Illuminate\Support\Facades\Route;

/*
| Public routes are listed in tests/Feature/Security/RouteSecurityTest.php (PUBLIC allowlist);
| every other route must be authenticated. Rate limiters: AppServiceProvider + config/security.php.
*/
Route::prefix('student')->group(function () {
    Route::post('register', [StudentAuthController::class, 'register'])->middleware('throttle:register');
    Route::post('login', [StudentAuthController::class, 'login'])->middleware('login.throttle:student');

    Route::middleware(['auth:student', 'throttle:app'])->group(function () {
        Route::get('me', [MeController::class, 'student']);
        Route::post('logout', [SessionController::class, 'logout']);
        Route::post('logout-all', [SessionController::class, 'logoutAll']);
    });
});

/*
| Public reference data for the sign-up screen (no token; rate-limited per IP).
*/
Route::get('app/v1/academic-years', [AppAcademicYearController::class, 'index'])->middleware('throttle:public');
Route::get('app/v1/universities', [AppUniversityController::class, 'index'])->middleware('throttle:public');

/*
| Student app (guard: student).
*/
Route::prefix('app/v1')->middleware(['auth:student', 'throttle:app'])->whereNumber(['subscription', 'task', 'image', 'booking'])->group(function () {
    Route::get('verification', [AppVerificationController::class, 'show']);
    Route::post('verification', [AppVerificationController::class, 'store'])->middleware('throttle:uploads');
    Route::post('activations/check', [ActivationController::class, 'check']);
    Route::post('activations', [ActivationController::class, 'store']);
    Route::get('free-course', [FreeCourseController::class, 'show']); // announced before verification

    // Credits, course picking and tasks: verified students only. Someone else's record is a 404.
    Route::middleware('student.verified')->group(function () {
        Route::get('subscriptions', [SubscriptionController::class, 'index']);
        Route::get('subscriptions/{subscription}', [SubscriptionController::class, 'show']);
        Route::post('subscriptions/{subscription}/course', [SubscriptionController::class, 'pickCourse']);
        Route::put('free-course', [FreeCourseController::class, 'update']);
        Route::get('courses/available', [SubscriptionController::class, 'availableCourses']);

        Route::post('subscriptions/{subscription}/tasks', [TaskController::class, 'store'])->middleware('throttle:uploads');
        Route::patch('tasks/{task}', [TaskController::class, 'update']);
        Route::delete('tasks/{task}', [TaskController::class, 'destroy']);
        Route::post('tasks/{task}/images', [TaskController::class, 'storeImages'])->middleware('throttle:uploads');
        Route::delete('tasks/{task}/images/{image}', [TaskController::class, 'destroyImage']);

        // Booking inbox (docs/booking_rules.md). Someone else's booking is a 404.
        Route::get('bookings', [StudentBookingController::class, 'index']);
        Route::post('bookings/{booking}/accept', [StudentBookingController::class, 'accept']);
        Route::post('bookings/{booking}/reject', [StudentBookingController::class, 'reject']);
        Route::post('bookings/{booking}/cancel', [StudentBookingController::class, 'cancel']);
        Route::post('bookings/{booking}/complete', [StudentBookingController::class, 'complete']);
    });
});

/*
| Patient app (guard: patient).
*/
Route::prefix('app/v1/patient')->middleware(['auth:patient', 'throttle:app'])->whereNumber(['student', 'booking', 'entry'])->group(function () {
    Route::get('medical-conditions', [PatientProfileController::class, 'medicalConditions']);
    Route::get('profile', [PatientProfileController::class, 'show']);
    Route::put('profile', [PatientProfileController::class, 'update']);

    Route::get('filters', [PatientDoctorController::class, 'filters']);
    Route::get('doctors', [PatientDoctorController::class, 'index']);
    Route::get('doctors/{student}', [PatientDoctorController::class, 'show']);

    Route::get('bookings', [PatientBookingController::class, 'index']);
    Route::post('bookings', [PatientBookingController::class, 'store'])->middleware('idempotent');
    Route::get('bookings/{booking}', [PatientBookingController::class, 'show']);
    Route::post('bookings/{booking}/cancel', [PatientBookingController::class, 'cancel']);
    Route::post('bookings/{booking}/report', [PatientBookingController::class, 'report']);

    // Waiting list (docs/waitlist_rules.md)
    Route::get('waitlist', [PatientWaitlistController::class, 'show']);
    Route::post('waitlist', [PatientWaitlistController::class, 'store']);
    Route::post('waitlist/{entry}/confirm', [PatientWaitlistController::class, 'confirm']);
    Route::delete('waitlist/{entry}', [PatientWaitlistController::class, 'destroy']);
});

Route::prefix('patient')->group(function () {
    Route::post('register', [PatientAuthController::class, 'register'])->middleware('throttle:register');
    Route::post('login', [PatientAuthController::class, 'login'])->middleware('login.throttle:patient');

    Route::middleware(['auth:patient', 'throttle:app'])->group(function () {
        Route::get('me', [MeController::class, 'patient']);
        Route::post('logout', [SessionController::class, 'logout']);
        Route::post('logout-all', [SessionController::class, 'logoutAll']);
    });
});

/*
| Admin panel. Every route below requires an active admin; each one also names
| the permission it needs (matrix in config/admin_permissions.php).
| Hard rule: no admin endpoint may cancel, delete or edit a booking.
*/
Route::prefix('admin')->group(function () {
    Route::post('login', [AdminAuthController::class, 'login'])->middleware('login.throttle:admin');
    // MFA second step: wrong codes count in the same login throttle (they answer 401).
    Route::post('login/mfa', [AdminAuthController::class, 'loginMfa'])->middleware('login.throttle:admin');

    // One-time export download. No bearer token: the short-lived signature is the credential.
    Route::get('batches/{batch}/download', [BatchController::class, 'download'])
        ->name('admin.batches.download')
        ->middleware(['signed:relative', 'throttle:signed-links']);

    // Verification document. Same idea: short-lived signed link, no bearer token.
    Route::get('verifications/{verification}/document', [VerificationController::class, 'document'])
        ->name('admin.verifications.document')
        ->middleware(['signed:relative', 'throttle:signed-links']);

    // Sign out works even for a deactivated account or a restricted MFA-setup token.
    Route::middleware(['auth:admin', 'throttle:admin'])->group(function () {
        Route::post('logout', [SessionController::class, 'logout']);
        Route::post('logout-all', [SessionController::class, 'logoutAll']);
    });

    // MFA enrolment: the only routes a restricted (MFA-setup) token may call. docs/mfa.md
    Route::middleware(['auth:admin', 'admin.active', 'throttle:admin'])->group(function () {
        Route::post('mfa/setup', [MfaController::class, 'setup']);
        Route::post('mfa/confirm', [MfaController::class, 'confirm']);
    });

    Route::middleware(['auth:admin', 'admin.active', 'admin.mfa', 'throttle:admin'])->group(function () {
        Route::delete('mfa', [MfaController::class, 'disable']); // only when MFA is optional for the role
        Route::get('me', [AdminAuthController::class, 'me']);
        Route::post('me/password', [AdminUserController::class, 'changePassword'])->middleware('throttle:password'); // any admin, own password

        // Reads: any admin role
        Route::middleware('permission:read')->group(function () {
            Route::get('academic-years', [AcademicYearController::class, 'index']);
            Route::get('terms', [TermController::class, 'index']);
            Route::get('universities', [UniversityController::class, 'index']);
            Route::get('universities/{university}', [UniversityController::class, 'show']);
            Route::get('universities/{university}/courses', [CourseController::class, 'index']);
            Route::get('universities/{university}/tiers', [CardTierController::class, 'index']);
            Route::get('universities/{university}/offices', [OfficeController::class, 'index']);

            Route::get('batches', [BatchController::class, 'index']);
            Route::get('batches/{batch}', [BatchController::class, 'show']);

            Route::get('offices', [OfficeController::class, 'all']);
            Route::get('offices/{office}', [OfficeController::class, 'show']);
            Route::get('offices/{office}/ledger', [OfficeController::class, 'ledger']);

            Route::get('students', [StudentController::class, 'index']);
            Route::get('students/{student}', [StudentController::class, 'show']);

            Route::get('patients/stats', [PatientController::class, 'stats']);
            Route::get('patients', [PatientController::class, 'index']);
            Route::get('reports', [PatientController::class, 'reports']);
            Route::get('reports/{report}', [PatientController::class, 'report']);

            Route::get('fraud-alerts', [MonitoringController::class, 'fraudAlerts']);
            Route::get('nav-badges', [DashboardController::class, 'navBadges']);
            Route::get('dashboard', [DashboardController::class, 'show']);
        });

        // Activation log (card lookup permission: every role)
        Route::get('activation-attempts', [MonitoringController::class, 'activationAttempts'])->middleware('permission:cards.lookup');

        // «بحاجة تواصل» (names and phones): every role
        Route::middleware('permission:contacts.handle')->group(function () {
            Route::get('contacts', [ContactController::class, 'index']);
            Route::post('contacts/{contact}/done', [ContactController::class, 'done'])->whereNumber('contact');
        });

        // Fraud review: super admin + auditor
        Route::post('fraud-alerts/{alert}/review', [MonitoringController::class, 'review'])->middleware('permission:fraud.review');

        // Card visibility: super admin + auditor
        Route::post('students/{student}/card-visibility', [StudentController::class, 'cardVisibility'])
            ->middleware('permission:students.card_visibility');

        // Panel users: super admin only
        Route::middleware('permission:admins.manage')->group(function () {
            Route::get('admins', [AdminUserController::class, 'index']);
            Route::post('admins', [AdminUserController::class, 'store']);
            Route::patch('admins/{admin}', [AdminUserController::class, 'update']);
            Route::post('admins/{admin}/mfa/reset', [MfaController::class, 'reset']);
        });

        // Support actions (every role; support's manual credits are capped in the service)
        Route::post('students/{student}/manual-credits', [StudentController::class, 'manualCredit'])
            ->middleware('permission:students.manual_credit');
        Route::post('students/{student}/change-university', [StudentController::class, 'changeUniversity'])
            ->middleware('permission:students.change_university');

        // Report actions (every role). No route anywhere cancels, deletes or edits a booking.
        Route::post('reports/{report}/actions', [PatientController::class, 'reportAction'])
            ->middleware('permission:reports.handle');

        // Office finance: super admin + auditor
        Route::post('offices/{office}/payments', [OfficeController::class, 'payment'])
            ->middleware(['permission:offices.collect', 'idempotent']);
        Route::post('offices/{office}/adjustments', [OfficeController::class, 'adjustment'])
            ->middleware('permission:offices.adjust');

        // Verification review: super admin + auditor (ID documents are personal data)
        Route::middleware('permission:verifications.review')->group(function () {
            Route::get('verifications', [VerificationController::class, 'index']);
            Route::get('verifications/{verification}', [VerificationController::class, 'show']);
            Route::post('verifications/{verification}/decision', [VerificationController::class, 'decision']);
        });

        Route::get('cards/{serial}', [CardController::class, 'show'])->middleware('permission:cards.lookup');

        // Photo moderation (every role): removes one task photo, audited with the reason.
        Route::delete('task-images/{taskImage}', [TaskImageController::class, 'destroy'])->middleware('permission:task_images.remove');

        // Batches: create/generate (super admin), approve large batches (super admin, auditor)
        Route::middleware('permission:batches.create')->group(function () {
            Route::post('batches/preview', [BatchController::class, 'preview']);
            Route::post('batches', [BatchController::class, 'store'])->middleware('idempotent');
            Route::post('batches/{batch}/retry-generation', [BatchController::class, 'retryGeneration']);
            Route::post('batches/{batch}/export', [BatchController::class, 'export']);
        });
        Route::post('batches/{batch}/approve', [BatchController::class, 'approve'])->middleware('permission:batches.approve');

        // Deliver / disable: super admin only
        Route::middleware('permission:batches.deliver')->group(function () {
            Route::post('batches/{batch}/deliver', [BatchController::class, 'deliver']);
            Route::post('batches/{batch}/disable', [BatchController::class, 'disable']);
        });

        // Academic years: super admin only (no delete; deactivate instead)
        Route::middleware('permission:academic_years.manage')->group(function () {
            Route::post('academic-years', [AcademicYearController::class, 'store']);
            Route::patch('academic-years/{academicYear}', [AcademicYearController::class, 'update']);
        });

        // Terms (dates of the free course): super admin only, no delete
        Route::middleware('permission:terms.manage')->group(function () {
            Route::post('terms', [TermController::class, 'store']);
            Route::patch('terms/{term}', [TermController::class, 'update']);
        });

        // Catalog writes: super admin only
        Route::middleware('permission:catalog.manage')->group(function () {
            Route::post('universities', [UniversityController::class, 'store']);
            Route::put('universities/{university}', [UniversityController::class, 'update']);
            Route::patch('universities/{university}', [UniversityController::class, 'update']);
            Route::delete('universities/{university}', [UniversityController::class, 'destroy']);

            Route::post('universities/{university}/courses', [CourseController::class, 'store']);
            Route::put('courses/{course}', [CourseController::class, 'update']);

            Route::post('universities/{university}/tiers', [CardTierController::class, 'store']);
            Route::put('tiers/{tier}', [CardTierController::class, 'update']);

            Route::post('universities/{university}/offices', [OfficeController::class, 'store']);
            Route::put('offices/{office}', [OfficeController::class, 'update']);
        });
    });
});
