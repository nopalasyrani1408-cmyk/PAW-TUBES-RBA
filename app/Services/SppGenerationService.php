<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Billing;
use App\Models\User;
use App\Support\AtomicCodeGenerator;
use App\Support\RbaPeriod;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SppGenerationService
{
    public function __construct(
        private BillingObligationService $obligationService,
        private EmailNotificationService $emailService
    ) {}

    public function preview(string $periodeBulan): array
    {
        $eval = $this->obligationService->evaluatePeriod($periodeBulan);

        return [
            'periode_bulan' => $eval['periode_bulan'],
            'eligible' => $eval['siap_terbit'],
            'skipped' => array_merge($eval['sudah_tercakup'], $eval['tidak_berlaku']),
            'sudah_tercakup' => $eval['sudah_tercakup'],
            'tidak_berlaku' => $eval['tidak_berlaku'],
            'needs_review' => $eval['perlu_tinjauan'],
            'counts' => $eval['counts'],
            'subtotals' => $eval['subtotals'],
            'estimated_total' => $eval['subtotals']['siap_terbit'],
            'snapshot_hash' => $eval['snapshot_hash'],
        ];
    }

    public function publish(string $periodeBulan, User $actor, ?string $expectedSnapshotHash = null): array
    {
        $preview = $this->preview($periodeBulan);

        if ($expectedSnapshotHash !== null && $expectedSnapshotHash !== '' && !hash_equals($preview['snapshot_hash'], $expectedSnapshotHash)) {
            return [
                'ok' => false,
                'stale_preview' => true,
                'created_count' => 0,
                'skipped_count' => count($preview['skipped']),
                'review_count' => count($preview['needs_review']),
                'created' => [],
                'message' => 'Daftar pratinjau berubah sejak terakhir dimuat. Muat ulang pratinjau sebelum menerbitkan SPP.',
            ];
        }

        $created = [];
        $skippedRaceCount = 0;

        foreach ($preview['eligible'] as $item) {
            $enr = $item['enrollment'];
            $tarif = (int) $item['tarif'];
            $dueDate = $item['jatuh_tempo'];

            try {
                $billing = DB::transaction(function () use ($enr, $tarif, $dueDate, $preview, $actor) {
                    $exists = $this->obligationService->isMonthCovered(
                        $enr->student_id,
                        $enr->program_id,
                        $preview['periode_bulan']
                    );
                    if ($exists !== null) {
                        return null;
                    }

                    $prefix = 'INV-' . str_replace('-', '', $preview['periode_bulan']) . '-';
                    $kode = AtomicCodeGenerator::next($prefix, 4, 'billings', 'kode_tagihan');

                    $createdBill = Billing::create([
                        'kode_tagihan' => $kode,
                        'student_id' => $enr->student_id,
                        'program_id' => $enr->program_id,
                        'enrollment_id' => $enr->id,
                        'created_by' => $actor->id,
                        'periode_bulan' => $preview['periode_bulan'],
                        'jenis_tagihan' => 'spp_bulanan',
                        'tanggal_terbit' => RbaPeriod::now()->toDateString(),
                        'jatuh_tempo' => $dueDate->toDateString(),
                        'harga_program' => $tarif,
                        'biaya_modul' => 0,
                        'diskon' => 0,
                        'total_bayar' => $tarif,
                        'status' => 'belum_lunas',
                        'payment_process_status' => 'belum_bayar',
                        'catatan' => "SPP bulanan periode {$preview['periode_bulan']}.",
                    ]);

                    $this->obligationService->reserveAllocationsForBilling($createdBill, $preview['periode_bulan'], 1);

                    return $createdBill;
                });
            } catch (QueryException) {
                // Another concurrent publisher claimed this unique allocation key first.
                $skippedRaceCount++;
                continue;
            }

            if (!$billing) {
                $skippedRaceCount++;
                continue;
            }

            $created[] = $billing;

            // Dispatch email strictly after commit with stable dedupe key (RBA-03).
            $wali = $enr->student?->wali;
            if ($wali) {
                $nominal = 'Rp ' . number_format($billing->total_bayar, 0, ',', '.');
                $dueLabel = $dueDate->translatedFormat('d F Y');
                $this->emailService->send(
                    eventKey: 'spp_published',
                    recipientEmail: $wali->email,
                    subject: "Tagihan SPP {$preview['periode_bulan']} Terbit ({$enr->student->nama_siswa})",
                    bodySummary: "Tagihan SPP periode {$preview['periode_bulan']} ({$billing->kode_tagihan}) untuk {$enr->student->nama_siswa} sebesar {$nominal} telah terbit. Batas bayar: {$dueLabel}. Status: Belum Lunas.",
                    actionUrl: route('wali.tagihan.show', $billing),
                    actionLabel: 'Buka Tagihan',
                    recipientUser: $wali,
                    dedupeKey: "spp_pub:{$billing->id}"
                );
            }
        }

        AuditLog::record($actor->id, 'spp_mass_published', 'Billing', null, "Periode {$preview['periode_bulan']}", null, [
            'created_count' => count($created),
            'skipped_count' => count($preview['skipped']) + $skippedRaceCount,
            'review_count' => count($preview['needs_review']),
        ]);

        return [
            'ok' => true,
            'stale_preview' => false,
            'created_count' => count($created),
            'skipped_count' => count($preview['skipped']) + $skippedRaceCount,
            'review_count' => count($preview['needs_review']),
            'created' => $created,
        ];
    }

    // Cross-month H-5 reminder (e.g. due 2027-02-01 triggers on 2027-01-27), skipping paid/cancelled/under-review invoices (FR-10, U19, RBA-36).
    public function sendH5Reminders(?Carbon $asOf = null): int
    {
        $today = RbaPeriod::now($asOf)->startOfDay();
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
            $dueKey = $billing->jatuh_tempo->toDateString();

            $log = $this->emailService->send(
                eventKey: 'spp_reminder_h5',
                recipientEmail: $wali->email,
                subject: "Pengingat H-5 SPP {$billing->periode_bulan} ({$billing->student->nama_siswa})",
                bodySummary: "Pengingat H-5: tagihan SPP {$billing->periode_bulan} ({$billing->kode_tagihan}) untuk {$billing->student->nama_siswa} sebesar {$nominal} berstatus Belum Lunas. Batas bayar {$dueLabel}. Pengingat berhenti otomatis saat Lunas.",
                actionUrl: route('wali.tagihan.show', $billing),
                actionLabel: 'Buka Tagihan',
                recipientUser: $wali,
                dedupeKey: "spp_h5:{$billing->id}:{$dueKey}"
            );

            if ($log->status === 'sent') {
                $billing->update(['spp_reminder_h5_sent_at' => RbaPeriod::now($asOf)]);
                $sentCount++;
            }
        }

        return $sentCount;
    }
}
