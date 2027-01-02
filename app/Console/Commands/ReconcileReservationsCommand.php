<?php

namespace App\Console\Commands;

use App\Services\ReservationReconciliationService;
use Illuminate\Console\Command;

class ReconcileReservationsCommand extends Command
{
    protected $signature = 'rba:reconcile-reservations';

    protected $description = 'Melepaskan reservasi kursi 24 jam yang sudah kedaluwarsa tanpa bukti pemeriksaan';

    public function handle(ReservationReconciliationService $service): int
    {
        $expired = $service->expireStaleReservations();
        $this->info("Rekonsiliasi reservasi selesai: {$expired} reservasi kedaluwarsa dilepaskan.");

        return self::SUCCESS;
    }
}
