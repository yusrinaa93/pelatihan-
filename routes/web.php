<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\CourseRegistrationController;
use App\Http\Controllers\DutyController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\GuestCourseController;
use App\Http\Controllers\MyCourseController;
use App\Http\Controllers\PresenceController;
use Illuminate\Support\Facades\Route;

// --- RUTE PUBLIK ---
Route::get('/', [GuestCourseController::class, 'home'])->name('home');
Route::get('/about', [GuestCourseController::class, 'about'])->name('about');
Route::get('/pelatihan', [GuestCourseController::class, 'index'])->name('guest.courses');

// --- AUTH ---
Route::get('/register', [AuthController::class, 'showRegistrationForm'])->name('register');
Route::post('/register', [AuthController::class, 'register']);
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// --- RUTE TERPROTEKSI ---
Route::middleware('auth')->group(function () {
    // Pendaftaran pelatihan (wajib profil lengkap)
    Route::middleware('ensureProfileCompleted')->group(function () {
        Route::get('/pendaftaran-kursus/{course?}', [CourseRegistrationController::class, 'create'])->name('course.register.form');
        Route::post('/pendaftaran-kursus', [CourseRegistrationController::class, 'store'])->name('course.register.store');
    });

    Route::get('/courses', [CourseController::class, 'index'])->name('courses');
    Route::get('/faq', [CourseController::class, 'faq'])->name('faq');

    // Pelatihan saya
    Route::get('/my-courses', [MyCourseController::class, 'index'])->name('my-courses');
    Route::get('/my-courses/{course}', [MyCourseController::class, 'show'])->name('my-courses.show');

    // Presensi (sebelumnya di luar auth → bisa tercatat tanpa user)
    Route::post('/presence', [PresenceController::class, 'store'])->name('presence.store');

    // Tugas
    Route::post('/duty/{id}/upload', [DutyController::class, 'upload'])->name('duty.upload');
    Route::get('/duties/{duty}/download', [DutyController::class, 'downloadAttachment'])->name('duties.download');
    Route::get('/duty-submissions/{submission}/download', [DutyController::class, 'downloadSubmission'])->name('duty-submissions.download');

    // Ujian
    Route::get('/exams/start/{exam}', [ExamController::class, 'show'])->name('exams.show');
    Route::post('/exams/submit/{exam}', [ExamController::class, 'submit'])->name('exams.submit');
    Route::get('/exams/result/{examResult}', [ExamController::class, 'result'])->name('exams.result');

    // Sertifikat
    Route::get('/my-certificates', [CertificateController::class, 'index'])->name('certificate.index');
    Route::get('/my-courses/certificate/{course}/check', [CertificateController::class, 'check'])->name('certificate.check');
    Route::post('/my-courses/certificate/{course}/generate', [CertificateController::class, 'generate'])->name('certificate.generate');

    // Akun
    Route::get('/account', [AccountController::class, 'index'])->name('account');
    Route::patch('/account/profile', [AccountController::class, 'updateProfile'])->name('account.updateProfile');
    Route::patch('/account/password', [AccountController::class, 'updatePassword'])->name('account.updatePassword');
});
