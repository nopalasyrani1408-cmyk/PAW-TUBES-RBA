<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\Enrollment;
use App\Models\User;
use Carbon\Carbon;

class SppGenerationService
{
    public function __construct(
        private EnrollmentEligibilityService $eligibilityService,
        private EmailNotificationService $emailService
    ) {}

    public function preview(string $periodeBulan): array
    {
        $enrollments = Enrollment::with(['student.wali', 'program', 'studyClass'])
            ->whereIn('status', ['aktif', 'berhenti'])
            ->get();

        $eligible = [];
        $skipped = [];

        foreach ($enrollments as $enr) {
            if ($enr->status === 'berhenti' || !$enr->student?->status_aktif || $enr->student?->berhenti_at !== null) {
                $skipped[] = [
                    'enrollment' => $enr,
                    'reason' => 'Siswa berhenti / nonaktif',
                ];
                continue;
            }

            if ($enr->program?->satuan_tarif === 'per_pertemuan') {
                $skipped[] = [
                    'enrollment' => $enr,
                    'reason' => 'Layanan per sesi (Home Visit), ditagih per kesepakatan sesi',
                ];
                continue;
            }

            $alreadyBilled = Billing::where('enrollment_id', $enr->id)
                ->where('periode_bulan', $periodeBulan)
                ->whereNull('cancelled_at')
                ->exists();

            if ($alreadyBilled) {
                $skipped[] = [
                    'enrollment' => $enr,
                    'reason' => 'Sudah ditagih pada periode ini (pendaftaran awal / SPP terbit)',
                ];
                continue;
            }

            $tarif = (int) ($enr->tarif_disetujui ?: $enr->program->tarif);
            $payDay = (int) ($enr->student->tanggal_gajian_ortu ?: 1);
            $periodDate = Carbon::createFromFormat('Y-m', $periodeBulan)->startOfMonth();
            $dueDate = $periodDate->copy()->day(min($payDay, $periodDate->daysInMonth));

            $eligible[] = [
                'enrollment' => $enr,
                'tarif' => $tarif,
                'jatuh_tempo' => $dueDate,
            ];
        }

        return [
            'periode_bulan' => $periodeBulan,
            'eligible' => $eligible,
            'skipped' => $skipped,
            'estimated_total' => collect($eligible)->sum('tarif'),
        ];
    }

    public function publish(string $periodeBulan, User $actor): array
    {
        $preview = $this->preview($periodeBulan);
        $created = [];

        foreach ($preview['eligible'] as $item) {
            $enr = $item['enrollment'];
            $tarif = $item['tarif'];
            $dueDate = $item['jatuh_tempo'];

            $exists = Billing::where('enrollment_id', $enr->id)
                ->where('periode_bulan', $periodeBulan)
                ->whereNull('cancelled_at')
                ->exists();

            if ($exists) {
                continue;
            }

            $billing = Billing::create([
                'kode_tagihan' => $this->eligibilityService->generateInvoiceCode($periodeBulan),
                'student_id' => $enr->student_id,
                'program_id' => $enr->program_id,
                'enrollment_id' => $enr->id,
                'created_by' => $actor->id,
                'periode_bulan' => $periodeBulan,
                'jenis_tagihan' => 'spp_bulanan',
                'tanggal_terbit' => now()->toDateString(),
                'jatuh_tempo' => $dueDate->toDateString(),
                'harga_program' => $tarif,
                'biaya_modul' => 0,
                'diskon' => 0,
                'total_bayar' => $tarif,
                'status' => 'belum_lunas',
                'payment_process_status' => 'belum_bayar',
                'catatan' => "SPP bulanan periode {$periodeBulan}.",
            ]);

            $created[] = $billing;

            $wali = $enr->student?->wali;
            if ($wali) {
                $nominal = 'Rp ' . number_format($billing->total_bayar, 0, ',', '.');
                $dueLabel = $dueDate->translatedFormat('d F Y');
                $this->emailService->send(
                    eventKey: 'spp_published',
                    recipientEmail: $wali->email,
                    subject: "Tagihan SPP {$periodeBulan} Terbit ({$enr->student->nama_siswa})",
                    bodySummary: "Tagihan SPP periode {$periodeBulan} ({$billing->kode_tagihan}) untuk {$enr->student->nama_siswa} sebesar {$nominal} telah terbit. Batas bayar: {$dueLabel}. Status: Belum Lunas.",
                    actionUrl: route('wali.tagihan.show', $billing),
                    actionLabel: 'Buka Tagihan',
                    recipientUser: $wali,
                    dedupeKey: "spp_pub:{$billing->id}"
                );
            }
        }

        AuditLog::record($actor->id, 'spp_mass_published', 'Billing', null, "Periode {$periodeBulan}", null, [
            'created_count' => count($created),
            'skipped_count' => count($preview['skipped']),
        ]);

        return [
            'created_count' => count($created),
            'skipped_count' => count($preview['skipped']),
            'created' => $created,
        ];
    }

    // Cross-month H-5 reminder (e.g. due 2027-01-01 triggers on 2026-12-27), skipping paid/cancelled/under-review invoices (FR-10, U19).
    public function sendH5Reminders(?Carbon $asOf = null): int
    {
        $today = ($asOf ?? now())->copy()->startOfDay();
        $targetDueDate = $today->copy()->addDays(5)->toDateString();

        $billings = Billing::with(['student.wali', 'program'])
            ->where('jenis_tagihan', 'spp_bulanan')
            ->where('status', 'belum_lunas')
            ->whereNull('cancelled_at')
            ->whereNotIn('payment_process_status', ['bukti_sedang_diperiksa', 'perlu_pemeriksaan_selisih'])
            ->whereDate('jatuh_tempo', $targetDueDate)
            ->whereNull('spp_reminder_h5_sent_at')
            ->get();

        $sentCount = 0;

        foreach ($billings as $billing) {
            $wali = $billing->student?->wali;
            if (!$wali) {
                continue;
            }

            $nominal = 'Rp ' . number_format($billing->total_bayar, 0, ',', '.');
            $dueLabel = $billing->jatuh_tempo->translatedFormat('d F Y');

            $log = $this->emailService->send(
                eventKey: 'spp_reminder_h5',
                recipientEmail: $wali->email,
                subject: "Pengingat H-5 SPP {$billing->periode_bulan} ({$billing->student->nama_siswa})",
                bodySummary: "Pengingat H-5: tagihan SPP {$billing->periode_bulan} ({$billing->kode_tagihan}) untuk {$billing->student->nama_siswa} sebesar {$nominal} berstatus Belum Lunas. Batas bayar {$dueLabel}. Pengingat berhenti otomatis saat Lunas.",
                actionUrl: route('wali.tagihan.show', $billing),
                actionLabel: 'Buka Tagihan',
                recipientUser: $wali,
                dedupeKey: "spp_h5:{$billing->id}:{$today->toDateString()}"
            );

            if ($log->status === 'sent') {
                $billing->update(['spp_reminder_h5_sent_at' => now()]);
                $sentCount++;
            }
        }

        return $sentCount;
    }
}
