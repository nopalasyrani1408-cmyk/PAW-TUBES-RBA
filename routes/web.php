<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\Pemilik\AcademicResourceController;
use App\Http\Controllers\Pemilik\BillingController;
use App\Http\Controllers\Pemilik\DashboardController;
use App\Http\Controllers\Pemilik\EnrollmentController;
use App\Http\Controllers\Pemilik\ExpenseController;
use App\Http\Controllers\Pemilik\ProgramController;
use App\Http\Controllers\Pemilik\ReportController;
use App\Http\Controllers\Pemilik\SettingController;
use App\Http\Controllers\Pemilik\StudentController;
use App\Http\Controllers\Pemilik\StudyClassController;
use App\Http\Controllers\Pemilik\UserController;
use App\Http\Controllers\Pemilik\VerifikasiController;
use App\Http\Controllers\Wali\PortalWaliController;
use Illuminate\Support\Facades\Route;

// Public catalog & authentication
Route::get('/', [AuthController::class, 'beranda'])->name('beranda');
Route::get('/program/{program}/pilih', [AuthController::class, 'selectProgram'])->name('program.select');
Route::post('/coba-kelas', [AuthController::class, 'storeTrialRequest'])->name('trial.store');
Route::get('/cek-kuitansi/{receiptNumber}', [AuthController::class, 'verifyReceipt'])->name('receipt.verify');
Route::get('/materi/{material}/unduh', [AcademicResourceController::class, 'downloadMaterial'])->middleware('auth')->name('materials.download');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->name('register.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::get('/aktivasi/menunggu', [AuthController::class, 'activationNotice'])->name('activation.notice');
Route::get('/aktivasi/{token}', [AuthController::class, 'activate'])->name('activation.verify');
Route::post('/aktivasi/kirim-ulang', [AuthController::class, 'resendActivation'])->name('activation.resend');

Route::get('/undangan/{token}', [AuthController::class, 'showInvitation'])->name('invitation.show');
Route::post('/undangan/{token}', [AuthController::class, 'acceptInvitation'])->name('invitation.accept');

Route::get('/lupa-sandi', [AuthController::class, 'showForgotPassword'])->name('password.request');
Route::post('/lupa-sandi', [AuthController::class, 'sendResetLink'])->name('password.email');
Route::get('/reset-sandi/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
Route::post('/reset-sandi', [AuthController::class, 'resetPassword'])->name('password.update');

Route::post('/webhooks/midtrans', [MidtransWebhookController::class, 'handle'])->name('webhooks.midtrans');

// Portal Pemilik (6 integrated PRD 2.0 menus)
Route::middleware(['auth', 'role:pemilik'])->prefix('pemilik')->name('pemilik.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::resource('students', StudentController::class)->except(['create', 'show', 'edit']);
    Route::post('/students/bantu-daftar', [StudentController::class, 'assistEnroll'])->name('students.assist');
    Route::post('/students/{student}/berhenti', [StudentController::class, 'markStopped'])->name('students.stop');
    Route::post('/students/{student}/aktifkan', [StudentController::class, 'reactivate'])->name('students.reactivate');
    Route::post('/students/{student}/rapor', [StudentController::class, 'storeProgressReport'])->name('students.rapor.store');
    Route::post('/students/{student}/sertifikat', [StudentController::class, 'storeCertificate'])->name('students.certificate.store');
    Route::get('/sertifikat/{certificate}', [StudentController::class, 'showCertificate'])->name('certificate.show');
    Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::resource('programs', ProgramController::class)->except(['create', 'show', 'edit']);
    Route::resource('classes', StudyClassController::class)->except(['create', 'show', 'edit']);
    Route::post('/classes/{class}/sessions/generate', [StudyClassController::class, 'generateSessions'])->name('classes.sessions.generate');
    Route::post('/sessions/{session}/replace-tentor', [StudyClassController::class, 'replaceTentor'])->name('sessions.replace');
    Route::post('/sessions/{session}/cancel', [StudyClassController::class, 'cancelSession'])->name('sessions.cancel');
    Route::post('/sessions/{session}/close', [StudyClassController::class, 'closeSession'])->name('sessions.close');
    Route::post('/sessions/{session}/bayar-honor', [StudyClassController::class, 'paySessionHonor'])->name('sessions.pay-honor');
    Route::post('/session-requests/{sessionRequest}/decide', [StudyClassController::class, 'decideRequest'])->name('session-requests.decide');

    Route::get('/tentor-materi', [AcademicResourceController::class, 'index'])->name('resources.index');
    Route::post('/tentor', [AcademicResourceController::class, 'storeTutor'])->name('tutors.store');
    Route::put('/tentor/{tutor}', [AcademicResourceController::class, 'updateTutor'])->name('tutors.update');
    Route::delete('/tentor/{tutor}', [AcademicResourceController::class, 'destroyTutor'])->name('tutors.destroy');
    Route::post('/materi', [AcademicResourceController::class, 'storeMaterial'])->name('materials.store');
    Route::delete('/materi/{material}', [AcademicResourceController::class, 'destroyMaterial'])->name('materials.destroy');

    Route::get('/penempatan-kelas', [EnrollmentController::class, 'index'])->name('enrollments.index');
    Route::post('/penempatan-kelas/{enrollment}', [EnrollmentController::class, 'assignClass'])->name('enrollments.assign');
    Route::post('/pengajuan/{enrollment}/setujui', [EnrollmentController::class, 'approve'])->name('enrollments.approve');
    Route::post('/pengajuan/{enrollment}/alternatif', [EnrollmentController::class, 'offerAlternative'])->name('enrollments.alternative');
    Route::post('/pengajuan/{enrollment}/tolak', [EnrollmentController::class, 'reject'])->name('enrollments.reject');
    Route::post('/trial/{trialRequest}/status', [EnrollmentController::class, 'updateTrialStatus'])->name('trial.status');
    Route::post('/waitlist/{waitlist}/status', [EnrollmentController::class, 'updateWaitlistStatus'])->name('waitlist.status');

    Route::get('/tagihan', [BillingController::class, 'index'])->name('billings.index');
    Route::get('/tagihan/buat', [BillingController::class, 'create'])->name('billings.create');
    Route::post('/tagihan', [BillingController::class, 'store'])->name('billings.store');
    Route::get('/tagihan/spp-massal', [BillingController::class, 'sppPreview'])->name('billings.spp.preview');
    Route::post('/tagihan/spp-massal', [BillingController::class, 'sppPublish'])->name('billings.spp.publish');
    Route::post('/tagihan/spp-pengingat-h5', [BillingController::class, 'sendH5Reminders'])->name('billings.spp.remind');
    Route::post('/tagihan/{billing}/batal', [BillingController::class, 'cancel'])->name('billings.cancel');

    Route::get('/verifikasi', [VerifikasiController::class, 'index'])->name('verifikasi');
    Route::post('/verifikasi/{billing}', [VerifikasiController::class, 'proses'])->name('verifikasi.proses');
    Route::get('/bukti/{billing}', [VerifikasiController::class, 'viewProof'])->name('bukti.show');

    Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/laporan/export-csv', [ReportController::class, 'exportCsv'])->name('reports.csv');
    Route::get('/laporan/export-pdf', [ReportController::class, 'exportPdf'])->name('reports.pdf');

    Route::post('/pengeluaran', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::put('/pengeluaran/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::post('/pengeluaran/{expense}/batal', [ExpenseController::class, 'cancel'])->name('expenses.cancel');
    Route::post('/koreksi-kas', [ExpenseController::class, 'storeCorrection'])->name('corrections.store');

    Route::get('/pengaturan', [SettingController::class, 'index'])->name('settings.index');
    Route::post('/pengaturan', [SettingController::class, 'update'])->name('settings.update');
    Route::post('/pengaturan/email/{emailLog}/kirim-ulang', [SettingController::class, 'retryEmail'])->name('settings.email.retry');
    Route::post('/promo', [SettingController::class, 'storePromo'])->name('promos.store');
    Route::post('/promo/{promo}/toggle', [SettingController::class, 'togglePromo'])->name('promos.toggle');
    Route::delete('/promo/{promo}', [SettingController::class, 'destroyPromo'])->name('promos.destroy');
    Route::post('/pengumuman', [SettingController::class, 'storeAnnouncement'])->name('announcements.store');
    Route::delete('/pengumuman/{announcement}', [SettingController::class, 'destroyAnnouncement'])->name('announcements.destroy');
    Route::post('/testimoni/{testimonial}/toggle', [SettingController::class, 'toggleTestimonial'])->name('testimonials.toggle');
});

// Portal Keluarga / Wali Murid (5 PRD 2.0 menus)
Route::middleware(['auth', 'role:wali'])->prefix('wali')->name('wali.')->group(function () {
    Route::get('/dashboard', [PortalWaliController::class, 'dashboard'])->name('dashboard');
    Route::post('/popup/persetujuan/{enrollment}/tutup', [PortalWaliController::class, 'dismissApprovalPopup'])->name('popup.approval.dismiss');
    Route::post('/popup/spp/tutup', [PortalWaliController::class, 'dismissSppPopup'])->name('popup.spp.dismiss');

    Route::get('/daftar-program', [PortalWaliController::class, 'formDaftar'])->name('daftar');
    Route::post('/daftar-program/estimasi', [PortalWaliController::class, 'estimateDaftar'])->name('daftar.estimate');
    Route::post('/daftar-program', [PortalWaliController::class, 'storeDaftar'])->name('daftar.store');
    Route::post('/waitlist', [PortalWaliController::class, 'storeWaitlist'])->name('waitlist.store');
    Route::post('/pengajuan/{enrollment}/respons-alternatif', [PortalWaliController::class, 'respondAlternative'])->name('pengajuan.respond');
    Route::post('/pengajuan/{enrollment}/tarik', [PortalWaliController::class, 'withdrawEnrollment'])->name('pengajuan.withdraw');

    Route::get('/jadwal', [PortalWaliController::class, 'jadwal'])->name('jadwal');
    Route::get('/jadwal/export-ics', [PortalWaliController::class, 'exportJadwalIcs'])->name('jadwal.ics');
    Route::post('/jadwal/{session}/permintaan', [PortalWaliController::class, 'storeSessionRequest'])->name('jadwal.request');
    Route::get('/sertifikat/{certificate}', [PortalWaliController::class, 'showCertificate'])->name('certificate.show');

    Route::get('/tagihan', [PortalWaliController::class, 'tagihan'])->name('tagihan');
    Route::get('/tagihan/{billing}', [PortalWaliController::class, 'showTagihan'])->name('tagihan.show');
    Route::get('/tagihan/{billing}/qris', [PortalWaliController::class, 'showQris'])->name('tagihan.qris');
    Route::post('/tagihan/{billing}/qris/periksa', [PortalWaliController::class, 'checkQrisStatus'])->name('tagihan.qris.check');
    Route::post('/tagihan/{billing}/qris/baru', [PortalWaliController::class, 'regenerateQris'])->name('tagihan.qris.new');
    Route::post('/tagihan/{billing}/qris/simulasi-bayar', [PortalWaliController::class, 'simulateQrisSettlement'])->name('tagihan.qris.simulate');

    Route::get('/tagihan/{billing}/transfer', [PortalWaliController::class, 'showTransfer'])->name('tagihan.transfer');
    Route::post('/tagihan/{billing}/upload', [PortalWaliController::class, 'uploadBukti'])->name('tagihan.upload');
    Route::post('/tagihan/{billing}/batal-daftar', [PortalWaliController::class, 'cancelRegistration'])->name('tagihan.cancel');
    Route::get('/tagihan/{billing}/kuitansi', [PortalWaliController::class, 'receipt'])->name('tagihan.receipt');
    Route::get('/bukti/{billing}', [PortalWaliController::class, 'viewProof'])->name('bukti.show');

    Route::get('/profil', [PortalWaliController::class, 'profil'])->name('profil');
    Route::post('/profil/kontak', [PortalWaliController::class, 'updateProfil'])->name('profil.update');
    Route::post('/profil/sandi', [PortalWaliController::class, 'updatePassword'])->name('profil.password');
    Route::post('/profil/anak', [PortalWaliController::class, 'storeChild'])->name('profil.child.store');
    Route::put('/profil/anak/{student}', [PortalWaliController::class, 'updateChild'])->name('profil.child.update');
    Route::delete('/profil/anak/{student}', [PortalWaliController::class, 'destroyChild'])->name('profil.child.destroy');
    Route::post('/profil/anak/{student}/nonaktifkan', [PortalWaliController::class, 'deactivateChild'])->name('profil.child.deactivate');
    Route::post('/profil/testimoni', [PortalWaliController::class, 'storeTestimonial'])->name('profil.testimonial.store');
});
