<?php

namespace App\Services;

use App\Models\Billing;
use App\Models\BillingAllocation;
use App\Models\Enrollment;
use App\Support\RbaPeriod;
use Illuminate\Support\Facades\DB;

class BillingObligationService
{
    /**
     * Evaluates all monthly SPP obligations for a strict YYYY-MM period without modifying data.
     * Classifies every enrollment strictly into: siap_terbit, sudah_tercakup, tidak_berlaku, perlu_tinjauan.
     */
    public function evaluatePeriod(string $periodeBulan): array
    {
        $periodStart = RbaPeriod::parseMonth($periodeBulan);
        if (!$periodStart) {
            throw new \InvalidArgumentException("Format periode bulan tidak valid: {$periodeBulan}");
        }
        $periodEnd = $periodStart->copy()->endOfMonth();
        $normalizedPeriod = $periodStart->format('Y-m');

        $enrollments = Enrollment::with(['student.wali', 'program', 'studyClass'])
            ->whereIn('status', ['aktif', 'berhenti'])
            ->orderBy('id')
            ->get();

        // Gather all active allocations (reserved/paid) and any conflict_review rows for this period.
        $activeAllocationsByKey = BillingAllocation::where('periode_bulan', $normalizedPeriod)
            ->whereIn('status', ['reserved', 'paid'])
            ->get()
            ->groupBy(fn (BillingAllocation $a) => BillingAllocation::makeActiveKey($a->student_id, $a->program_id, $normalizedPeriod));

        $conflictKeys = BillingAllocation::where('periode_bulan', $normalizedPeriod)
            ->where('status', 'conflict_review')
            ->get()
            ->map(fn (BillingAllocation $a) => BillingAllocation::makeActiveKey($a->student_id, $a->program_id, $normalizedPeriod))
            ->unique()
            ->flip()
            ->all();

        // Also scan legacy non-cancelled billings across covered months (3/6-month bundles, etc.)
        // in case a row existed before allocations were populated.
        $nonCancelledBillings = Billing::with('enrollment:id,paket_bulan')
            ->whereNull('cancelled_at')
            ->get();

        $legacyCoveredByKey = [];
        foreach ($nonCancelledBillings as $bill) {
            if (!$bill->student_id || !$bill->program_id || !RbaPeriod::isValidMonth($bill->periode_bulan)) {
                continue;
            }
            $paket = ($bill->jenis_tagihan === 'pendaftaran_awal' && $bill->enrollment)
                ? max(1, (int) ($bill->enrollment->paket_bulan ?? 1))
                : 1;
            $covered = RbaPeriod::coveredMonths($bill->periode_bulan, $paket);
            if (in_array($normalizedPeriod, $covered, true)) {
                $key = BillingAllocation::makeActiveKey($bill->student_id, $bill->program_id, $normalizedPeriod);
                $legacyCoveredByKey[$key][] = [
                    'billing_id' => $bill->id,
                    'jenis' => $bill->jenis_tagihan,
                    'start_periode' => $bill->periode_bulan,
                    'paket_bulan' => $paket,
                    'status' => $bill->status,
                ];
            }
        }

        // First pass: detect potentially eligible active enrollments per (student_id, program_id) to catch duplicates.
        $eligibleCandidatesByKey = [];
        $preclassified = [];

        foreach ($enrollments as $enr) {
            $student = $enr->student;
            $program = $enr->program;

            if (!$student || !$program) {
                $preclassified[] = $this->makeRow('tidak_berlaku', $enr, $normalizedPeriod, 0, null, 'Data siswa atau program tidak lengkap', []);
                continue;
            }

            if ($enr->status === 'berhenti' && ($enr->berhenti_at === null || $enr->berhenti_at->lte($periodEnd))) {
                $preclassified[] = $this->makeRow('tidak_berlaku', $enr, $normalizedPeriod, 0, null, 'Kepesertaan sudah berhenti efektif sebelum/pada periode ini', []);
                continue;
            }

            if (!$student->status_aktif && ($student->berhenti_at === null || $student->berhenti_at->lte($periodEnd))) {
                $preclassified[] = $this->makeRow('tidak_berlaku', $enr, $normalizedPeriod, 0, null, 'Siswa berhenti / nonaktif sebelum/pada periode ini', []);
                continue;
            }

            if ($student->berhenti_at !== null && $student->berhenti_at->lte($periodEnd)) {
                $preclassified[] = $this->makeRow('tidak_berlaku', $enr, $normalizedPeriod, 0, null, 'Siswa terjadwal berhenti efektif pada ' . $student->berhenti_at->toDateString(), []);
                continue;
            }

            if ($program->satuan_tarif === 'per_pertemuan') {
                $preclassified[] = $this->makeRow('tidak_berlaku', $enr, $normalizedPeriod, 0, null, 'Layanan per sesi (Home Visit), ditagih per kesepakatan kunjungan', []);
                continue;
            }

            // Determine effective start month (RBA-02): do not bill months before enrollment starts.
            $startPeriode = $this->effectiveStartPeriod($enr);
            if ($startPeriode !== null && $normalizedPeriod < $startPeriode) {
                $preclassified[] = $this->makeRow('tidak_berlaku', $enr, $normalizedPeriod, 0, null, "Periode sebelum tanggal mulai kepesertaan ({$startPeriode})", []);
                continue;
            }

            $key = BillingAllocation::makeActiveKey($enr->student_id, $enr->program_id, $normalizedPeriod);

            // Check existing conflict review quarantine first.
            if (isset($conflictKeys[$key])) {
                $activeIds = $this->collectActiveBillingIds($activeAllocationsByKey, $legacyCoveredByKey, $key);
                $tarif = $this->agreedMonthlyTariff($enr);
                $preclassified[] = $this->makeRow('perlu_tinjauan', $enr, $normalizedPeriod, $tarif, null, 'Terdapat konflik alokasi lama (conflict_review) yang perlu rekonsiliasi manual', $activeIds);
                continue;
            }

            // Check active allocation / legacy bundle coverage (RBA-01, RBA-02).
            $activeAllocs = $activeAllocationsByKey->get($key, collect());
            $legacyMatches = $legacyCoveredByKey[$key] ?? [];
            if ($activeAllocs->isNotEmpty() || $legacyMatches !== []) {
                $activeIds = $this->collectActiveBillingIds($activeAllocationsByKey, $legacyCoveredByKey, $key);
                $reason = $legacyMatches !== [] && $legacyMatches[0]['paket_bulan'] > 1
                    ? "Sudah tercakup paket prabayar {$legacyMatches[0]['paket_bulan']} bulan mulai {$legacyMatches[0]['start_periode']}"
                    : 'Sudah tercakup tagihan aktif pada periode ini (pendaftaran awal / SPP terbit)';
                $preclassified[] = $this->makeRow('sudah_tercakup', $enr, $normalizedPeriod, 0, null, $reason, $activeIds);
                continue;
            }

            $eligibleCandidatesByKey[$key][] = $enr;
        }

        // Second pass: quarantine duplicate active enrollments for the same (student_id, program_id) in the same month!
        foreach ($eligibleCandidatesByKey as $key => $group) {
            if (count($group) > 1) {
                foreach ($group as $enr) {
                    $tarif = $this->agreedMonthlyTariff($enr);
                    $payDay = (int) ($enr->student->tanggal_gajian_ortu ?: 1);
                    $dueDate = RbaPeriod::dueDateForPeriod($normalizedPeriod, $payDay);
                    $preclassified[] = $this->makeRow(
                        'perlu_tinjauan',
                        $enr,
                        $normalizedPeriod,
                        $tarif,
                        $dueDate,
                        'Ambigu: terdapat ' . count($group) . ' kepesertaan aktif paralel untuk siswa & program yang sama pada bulan ini',
                        []
                    );
                }
            } else {
                $enr = $group[0];
                $tarif = $this->agreedMonthlyTariff($enr);
                $payDay = (int) ($enr->student->tanggal_gajian_ortu ?: 1);
                $dueDate = RbaPeriod::dueDateForPeriod($normalizedPeriod, $payDay);
                $preclassified[] = $this->makeRow(
                    'siap_terbit',
                    $enr,
                    $normalizedPeriod,
                    $tarif,
                    $dueDate,
                    'Layak diterbitkan SPP bulanan',
                    []
                );
            }
        }

        // Sort deterministically by enrollment ID so snapshot hashes are stable.
        usort($preclassified, fn ($a, $b) => $a['enrollment_id'] <=> $b['enrollment_id']);

        $siapTerbit = array_values(array_filter($preclassified, fn ($r) => $r['category'] === 'siap_terbit'));
        $sudahTercakup = array_values(array_filter($preclassified, fn ($r) => $r['category'] === 'sudah_tercakup'));
        $tidakBerlaku = array_values(array_filter($preclassified, fn ($r) => $r['category'] === 'tidak_berlaku'));
        $perluTinjauan = array_values(array_filter($preclassified, fn ($r) => $r['category'] === 'perlu_tinjauan'));

        $hashPayload = array_map(fn ($r) => [
            $r['enrollment_id'],
            $r['student_id'],
            $r['program_id'],
            $r['tarif'],
            $r['due_date_iso'],
        ], $siapTerbit);

        return [
            'periode_bulan' => $normalizedPeriod,
            'siap_terbit' => $siapTerbit,
            'sudah_tercakup' => $sudahTercakup,
            'tidak_berlaku' => $tidakBerlaku,
            'perlu_tinjauan' => $perluTinjauan,
            'all_rows' => $preclassified,
            'counts' => [
                'siap_terbit' => count($siapTerbit),
                'sudah_tercakup' => count($sudahTercakup),
                'tidak_berlaku' => count($tidakBerlaku),
                'perlu_tinjauan' => count($perluTinjauan),
                'total' => count($preclassified),
            ],
            'subtotals' => [
                'siap_terbit' => array_sum(array_column($siapTerbit, 'tarif')),
                'perlu_tinjauan' => array_sum(array_column($perluTinjauan, 'tarif')),
            ],
            'snapshot_hash' => hash('sha256', $normalizedPeriod . '|' . json_encode($hashPayload)),
        ];
    }

    public function isMonthCovered(int $studentId, int $programId, string $periodeBulan, ?int $ignoreBillingId = null): ?array
    {
        $key = BillingAllocation::makeActiveKey($studentId, $programId, $periodeBulan);
        $alloc = BillingAllocation::where('active_key', $key)
            ->when($ignoreBillingId, fn ($q) => $q->where('billing_id', '!=', $ignoreBillingId))
            ->first();

        if ($alloc) {
            return [
                'source' => 'allocation',
                'billing_id' => $alloc->billing_id,
                'status' => $alloc->status,
                'reason' => "Bulan {$periodeBulan} sudah memiliki alokasi tagihan aktif (Billing #{$alloc->billing_id}).",
            ];
        }

        // Legacy fallback scan across multi-month initial bundles.
        $billings = Billing::with('enrollment:id,paket_bulan')
            ->where('student_id', $studentId)
            ->where('program_id', $programId)
            ->whereNull('cancelled_at')
            ->when($ignoreBillingId, fn ($q) => $q->where('id', '!=', $ignoreBillingId))
            ->get();

        foreach ($billings as $bill) {
            if (!RbaPeriod::isValidMonth($bill->periode_bulan)) {
                continue;
            }
            $paket = ($bill->jenis_tagihan === 'pendaftaran_awal' && $bill->enrollment)
                ? max(1, (int) ($bill->enrollment->paket_bulan ?? 1))
                : 1;
            if (in_array($periodeBulan, RbaPeriod::coveredMonths($bill->periode_bulan, $paket), true)) {
                return [
                    'source' => 'legacy_billing',
                    'billing_id' => $bill->id,
                    'status' => $bill->status,
                    'reason' => "Bulan {$periodeBulan} sudah tercakup oleh tagihan {$bill->kode_tagihan}" . ($paket > 1 ? " (paket {$paket} bulan mulai {$bill->periode_bulan})." : '.'),
                ];
            }
        }

        return null;
    }

    /**
     * Atomically reserves active allocation rows for every month covered by this billing.
     * Throws QueryException on unique active_key collision if another transaction claimed it first.
     */
    public function reserveAllocationsForBilling(Billing $billing, string $startYm, int $paketBulan = 1): array
    {
        $months = RbaPeriod::coveredMonths($startYm, $paketBulan);
        $status = $billing->isLunas() ? 'paid' : 'reserved';
        $created = [];

        foreach ($months as $ym) {
            $activeKey = BillingAllocation::makeActiveKey($billing->student_id, $billing->program_id, $ym);
            $created[] = BillingAllocation::create([
                'student_id' => $billing->student_id,
                'program_id' => $billing->program_id,
                'enrollment_id' => $billing->enrollment_id,
                'billing_id' => $billing->id,
                'periode_bulan' => $ym,
                'status' => $status,
                'active_key' => $activeKey,
            ]);
        }

        return $created;
    }

    public function markAllocationsPaid(Billing $billing): void
    {
        DB::transaction(function () use ($billing) {
            $existing = BillingAllocation::where('billing_id', $billing->id)->get();
            if ($existing->isNotEmpty()) {
                BillingAllocation::where('billing_id', $billing->id)
                    ->where('status', 'reserved')
                    ->update(['status' => 'paid', 'updated_at' => now()]);
                return;
            }

            if (RbaPeriod::isValidMonth($billing->periode_bulan)) {
                $paket = ($billing->jenis_tagihan === 'pendaftaran_awal' && $billing->enrollment)
                    ? max(1, (int) ($billing->enrollment->paket_bulan ?? 1))
                    : 1;
                foreach (RbaPeriod::coveredMonths($billing->periode_bulan, $paket) as $ym) {
                    $key = BillingAllocation::makeActiveKey($billing->student_id, $billing->program_id, $ym);
                    $taken = BillingAllocation::where('active_key', $key)->exists();
                    BillingAllocation::create([
                        'student_id' => $billing->student_id,
                        'program_id' => $billing->program_id,
                        'enrollment_id' => $billing->enrollment_id,
                        'billing_id' => $billing->id,
                        'periode_bulan' => $ym,
                        'status' => $taken ? 'conflict_review' : 'paid',
                        'active_key' => $taken ? null : $key,
                    ]);
                }
            }
        });
    }

    public function releaseAllocations(Billing $billing): void
    {
        BillingAllocation::where('billing_id', $billing->id)
            ->whereIn('status', ['reserved', 'conflict_review'])
            ->update([
                'status' => 'released',
                'active_key' => null,
                'updated_at' => now(),
            ]);
    }

    public function agreedMonthlyTariff(Enrollment $enr): int
    {
        if ($enr->tarif_disetujui !== null) {
            return max(0, (int) $enr->tarif_disetujui);
        }

        return max(0, (int) ($enr->program?->tarif ?? 0));
    }

    public function effectiveStartPeriod(Enrollment $enr): ?string
    {
        if (RbaPeriod::isValidMonth($enr->periode_bulan)) {
            return $enr->periode_bulan;
        }
        if ($enr->tanggal_daftar) {
            return $enr->tanggal_daftar->format('Y-m');
        }
        return null;
    }

    private function collectActiveBillingIds($activeAllocationsByKey, array $legacyCoveredByKey, string $key): array
    {
        $ids = $activeAllocationsByKey->get($key, collect())->pluck('billing_id')->all();
        foreach ($legacyCoveredByKey[$key] ?? [] as $row) {
            $ids[] = $row['billing_id'];
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }

    private function makeRow(
        string $category,
        Enrollment $enr,
        string $periodeBulan,
        int $tarif,
        ?\Carbon\CarbonInterface $dueDate,
        string $reason,
        array $activeBillingIds
    ): array {
        $start = $this->effectiveStartPeriod($enr);
        $paket = max(1, (int) ($enr->paket_bulan ?? 1));
        $covered = ($start && $enr->program?->satuan_tarif !== 'per_pertemuan')
            ? RbaPeriod::coveredMonths($start, $paket)
            : [];

        return [
            'category' => $category,
            'enrollment' => $enr,
            'enrollment_id' => $enr->id,
            'student_id' => $enr->student_id,
            'program_id' => $enr->program_id,
            'study_class_id' => $enr->study_class_id,
            'periode_mulai' => $start,
            'periode_akhir' => $enr->berhenti_at?->format('Y-m'),
            'status' => $enr->status,
            'tarif' => $tarif,
            'jatuh_tempo' => $dueDate,
            'due_date_iso' => $dueDate?->toDateString(),
            'covered_months' => $covered,
            'active_billing_ids' => $activeBillingIds,
            'reason' => $reason,
            'periode_bulan' => $periodeBulan,
        ];
    }
}
