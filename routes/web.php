<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Pemilik\BillingController;
use App\Http\Controllers\Pemilik\DashboardController;
use App\Http\Controllers\Pemilik\EnrollmentController;
use App\Http\Controllers\Pemilik\ProgramController;
use App\Http\Controllers\Pemilik\ReportController;
use App\Http\Controllers\Pemilik\StudentController;
use App\Http\Controllers\Pemilik\StudyClassController;
use App\Http\Controllers\Pemilik\UserController;
use App\Http\Controllers\Pemilik\VerifikasiController;
use App\Http\Controllers\Wali\PortalWaliController;
use Illuminate\Support\Facades\Route;

Route::get('/', [AuthController::class, 'beranda'])->name('beranda');
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->name('register.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware(['auth', 'role:pemilik'])->prefix('pemilik')->name('pemilik.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::resource('students', StudentController::class)->except(['create', 'show', 'edit']);
    Route::resource('programs', ProgramController::class)->except(['create', 'show', 'edit']);
    Route::resource('classes', StudyClassController::class)->except(['create', 'show', 'edit', 'update']);
    Route::resource('users', UserController::class)->only(['index', 'store', 'destroy']);

    Route::get('/penempatan-kelas', [EnrollmentController::class, 'index'])->name('enrollments.index');
    Route::post('/penempatan-kelas/{enrollment}', [EnrollmentController::class, 'assignClass'])->name('enrollments.assign');

    Route::get('/tagihan', [BillingController::class, 'index'])->name('billings.index');
    Route::get('/tagihan/buat', [BillingController::class, 'create'])->name('billings.create');
    Route::post('/tagihan', [BillingController::class, 'store'])->name('billings.store');

    Route::get('/verifikasi', [VerifikasiController::class, 'index'])->name('verifikasi');
    Route::post('/verifikasi/{billing}', [VerifikasiController::class, 'proses'])->name('verifikasi.proses');

    Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/laporan/export-csv', [ReportController::class, 'exportCsv'])->name('reports.csv');
    Route::get('/laporan/export-pdf', [ReportController::class, 'exportPdf'])->name('reports.pdf');
});

Route::middleware(['auth', 'role:wali'])->prefix('wali')->name('wali.')->group(function () {
    Route::get('/dashboard', [PortalWaliController::class, 'dashboard'])->name('dashboard');
    Route::get('/daftar-program', [PortalWaliController::class, 'formDaftar'])->name('daftar');
    Route::post('/daftar-program', [PortalWaliController::class, 'storeDaftar'])->name('daftar.store');
    Route::get('/tagihan', [PortalWaliController::class, 'tagihan'])->name('tagihan');
    Route::post('/tagihan/{billing}/upload', [PortalWaliController::class, 'uploadBukti'])->name('tagihan.upload');
});
