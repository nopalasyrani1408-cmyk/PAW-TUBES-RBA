<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Billing;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\PaymentAttempt;
use App\Models\SessionRequest;
use App\Models\Student;
use App\Models\StudyClass;
use App\Services\ClassDemandService;
use App\Services\FinancialReportService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private ClassDemandService $demandService,
        private FinancialReportService $reportService
    ) {}

    public function index(Request $request)
    {
        $demandMode = in_array($request->query('demand_mode'), ['pengajuan', 'lunas'], true)
            ? $request->query('demand_mode')
            : 'pengajuan';
        $demandPeriode = $request->query('periode', '');

        $finance = $this->reportService->build(
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString()
        );

        $demand = $this->demandService->summary($demandPeriode ?: null, $demandMode);

        // Unique active student profiles vs unique students enrolled in an active class (RBA-35).
        $totalSiswaAktif = Student::where('status_aktif', true)
            ->whereNull('berhenti_at')
            ->count();

        $totalSiswaDiKelasAktif = Enrollment::where('status', 'aktif')
            ->distinct('student_id')
            ->count('student_id');

        $classes = StudyClass::with(['program', 'sessions'])->where('status_terbit', 'dibuka')->get();
        $readyClasses = $classes->filter(fn (StudyClass $c) => $c->program?->butuh_penawaran || $c->hasBookableSessions());
        $totalSisaKuota = $readyClasses->sum(fn (StudyClass $c) => $c->availableSeatsCount());
        $emptyOpenClassesCount = $classes->count() - $readyClasses->count();

        $totalBelumLunas = $finance['total_belum_lunas'];
        $jumlahTagihanBelumLunas = $finance['count_belum_lunas'];

        $pendingProofs = Billing::with(['student', 'program'])
            ->where('status', 'belum_lunas')
            ->whereNull('cancelled_at')
            ->where('payment_process_status', 'bukti_sedang_diperiksa')
            ->oldest('updated_at')
            ->get();

        $needsReviewCases = PaymentAttempt::with(['billing.student', 'billing.program'])
            ->where('status', 'needs_review')
            ->oldest()
            ->get();

        $pendingEnrollments = Enrollment::with(['student', 'program', 'studyClass'])
            ->where('status', 'menunggu_persetujuan')
            ->oldest()
            ->get();

        $pendingScheduleRequests = SessionRequest::with(['student', 'classSession.studyClass'])
            ->where('status', 'menunggu')
            ->oldest()
            ->get();

        $sessionsWithoutTentor = ClassSession::with('studyClass')
            ->where('status', 'tentor_berhalangan')
            ->whereDate('tanggal', '>=', now()->toDateString())
            ->orderBy('tanggal')
            ->get();

        $actionQueue = collect();

        foreach ($needsReviewCases as $case) {
            $actionQueue->push([
                'priority' => 1,
                'badge' => 'Selisih / Dana Ganda',
                'badge_class' => 'badge-ditolak',
                'title' => ($case->billing->kode_tagihan ?? $case->order_id) . ' · ' . ($case->billing->student->nama_siswa ?? '-'),
                'meta' => 'Rp ' . number_format($case->amount, 0, ',', '.'),
                'waiting_since' => $case->created_at,
                'url' => route('pemilik.verifikasi', ['process' => 'perlu_pemeriksaan_selisih']),
                'cta' => 'Periksa Kasus',
            ]);
        }

        foreach ($sessionsWithoutTentor as $sess) {
            $actionQueue->push([
                'priority' => 2,
                'badge' => 'Ganti Tentor',
                'badge_class' => 'badge-info',
                'title' => $sess->tanggal->translatedFormat('D, d M') . ' ' . str_replace(':', '.', $sess->jam_mulai) . ' WIB · ' . $sess->studyClass->nama_kelas,
                'meta' => $sess->nama_tentor . ' berhalangan',
                'waiting_since' => $sess->updated_at,
                'url' => route('pemilik.classes.index'),
                'cta' => 'Cari Pengganti',
            ]);
        }

        foreach ($pendingProofs as $bill) {
            $actionQueue->push([
                'priority' => 3,
                'badge' => 'Bukti Transfer',
                'badge_class' => 'badge-ditolak',
                'title' => $bill->kode_tagihan . ' · ' . ($bill->student->nama_siswa ?? '-') . ' · Rp ' . number_format($bill->total_bayar, 0, ',', '.'),
                'meta' => 'Menunggu cocok mutasi',
                'waiting_since' => $bill->updated_at,
                'url' => route('pemilik.verifikasi', ['process' => 'bukti_sedang_diperiksa']),
                'cta' => 'Periksa Mutasi',
            ]);
        }

        foreach ($pendingEnrollments as $enr) {
            $actionQueue->push([
                'priority' => 4,
                'badge' => 'Pengajuan Kelas',
                'badge_class' => 'badge-belum_lunas',
                'title' => $enr->kode_pendaftaran . ' · ' . ($enr->student->nama_siswa ?? '-') . ' · ' . ($enr->studyClass->nama_kelas ?? $enr->program->nama_program),
                'meta' => $enr->jalur_pendaftaran === 'bantuan_pemilik' ? 'Dibantu Pemilik' : 'Mandiri',
                'waiting_since' => $enr->created_at,
                'url' => route('pemilik.enrollments.index'),
                'cta' => 'Tinjau Pengajuan',
            ]);
        }

        foreach ($pendingScheduleRequests as $req) {
            $actionQueue->push([
                'priority' => 5,
                'badge' => 'Ganti Jadwal Privat',
                'badge_class' => 'badge-info',
                'title' => ($req->student->nama_siswa ?? '-') . ' · ' . ($req->classSession->studyClass->nama_kelas ?? '-'),
                'meta' => $req->alasan,
                'waiting_since' => $req->created_at,
                'url' => route('pemilik.classes.index'),
                'cta' => 'Tinjau Jadwal',
            ]);
        }

        $actionQueue = $actionQueue->sortBy([
            ['priority', 'asc'],
            ['waiting_since', 'asc'],
        ])->values();

        $menungguVerifikasi = $pendingProofs->count();
        $pemasukanBulanIni = $finance['pemasukan_bruto'];
        $tagihanTerbaru = Billing::with(['student', 'program'])->whereNull('cancelled_at')->latest()->take(5)->get();
        $monthlyTrend = $this->reportService->monthlyTrend(6);

        return view('pemilik.dashboard', compact(
            'finance',
            'demand',
            'demandMode',
            'demandPeriode',
            'pemasukanBulanIni',
            'totalBelumLunas',
            'jumlahTagihanBelumLunas',
            'menungguVerifikasi',
            'totalSiswaAktif',
            'totalSiswaDiKelasAktif',
            'classes',
            'totalSisaKuota',
            'emptyOpenClassesCount',
            'actionQueue',
            'tagihanTerbaru',
            'monthlyTrend'
        ));
    }
}
