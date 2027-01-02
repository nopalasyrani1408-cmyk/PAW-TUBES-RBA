<?php

namespace App\Console\Commands;

use App\Services\BillingObligationService;
use App\Support\RbaPeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReconcileSppCommand extends Command
{
    protected $signature = 'rba:reconcile-spp {periode? : Periode bulan YYYY-MM} {--json : Keluarkan dalam format JSON tanpa data pribadi}';

    protected $description = 'Pemeriksaan rekonsiliasi SPP hanya baca (tanpa nama, kontak, atau bukti) beserta indeks tabel';

    public function handle(BillingObligationService $obligationService): int
    {
        $periode = $this->argument('periode') ?: RbaPeriod::nextMonth();
        if (!RbaPeriod::isValidMonth($periode)) {
            $this->error("Format periode tidak valid: {$periode}. Gunakan YYYY-MM.");
            return self::FAILURE;
        }

        $eval = $obligationService->evaluatePeriod($periode);
        $indexes = [
            'billings' => Schema::hasTable('billings') ? Schema::getIndexes('billings') : [],
            'billing_allocations' => Schema::hasTable('billing_allocations') ? Schema::getIndexes('billing_allocations') : [],
        ];

        $anonymousRows = array_map(fn ($r) => [
            'enrollment_id' => $r['enrollment_id'],
            'student_id' => $r['student_id'],
            'program_id' => $r['program_id'],
            'study_class_id' => $r['study_class_id'],
            'periode_mulai' => $r['periode_mulai'],
            'periode_akhir' => $r['periode_akhir'],
            'status' => $r['status'],
            'tarif_disetujui' => $r['tarif'],
            'covered_months' => $r['covered_months'],
            'active_billing_ids' => $r['active_billing_ids'],
            'category' => $r['category'],
            'reason' => $r['reason'],
        ], $eval['all_rows']);

        $conflictCount = Schema::hasTable('billing_allocations')
            ? DB::table('billing_allocations')->where('status', 'conflict_review')->count()
            : 0;

        if ($this->option('json')) {
            $this->line(json_encode([
                'periode_bulan' => $eval['periode_bulan'],
                'counts' => $eval['counts'],
                'subtotals' => $eval['subtotals'],
                'conflict_review_allocations' => $conflictCount,
                'snapshot_hash' => $eval['snapshot_hash'],
                'indexes' => $indexes,
                'rows' => $anonymousRows,
            ], JSON_PRETTY_PRINT));
            return self::SUCCESS;
        }

        $this->info("Rekonsiliasi SPP Periode {$eval['periode_bulan']} (Hanya Baca / Anonim)");
        $this->line('Snapshot Hash: ' . $eval['snapshot_hash']);
        $this->table(
            ['Kategori', 'Jumlah', 'Subtotal (Rp)'],
            [
                ['Siap terbit', $eval['counts']['siap_terbit'], number_format($eval['subtotals']['siap_terbit'], 0, ',', '.')],
                ['Sudah tercakup', $eval['counts']['sudah_tercakup'], '0'],
                ['Tidak berlaku', $eval['counts']['tidak_berlaku'], '0'],
                ['Perlu tinjauan', $eval['counts']['perlu_tinjauan'], number_format($eval['subtotals']['perlu_tinjauan'], 0, ',', '.')],
            ]
        );

        $this->table(
            ['ENR', 'STD', 'PRG', 'CLS', 'Mulai', 'Akhir', 'Status', 'Tarif', 'Active Bills', 'Kategori', 'Alasan'],
            array_map(fn ($r) => [
                $r['enrollment_id'],
                $r['student_id'],
                $r['program_id'],
                $r['study_class_id'] ?? '-',
                $r['periode_mulai'] ?? '-',
                $r['periode_akhir'] ?? '-',
                $r['status'],
                $r['tarif_disetujui'],
                $r['active_billing_ids'] === [] ? '-' : implode(',', $r['active_billing_ids']),
                $r['category'],
                $r['reason'],
            ], $anonymousRows)
        );

        $this->line("Alokasi status conflict_review di DB: {$conflictCount}");

        return self::SUCCESS;
    }
}
