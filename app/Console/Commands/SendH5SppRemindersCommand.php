<?php

namespace App\Console\Commands;

use App\Services\SppGenerationService;
use Illuminate\Console\Command;

class SendH5SppRemindersCommand extends Command
{
    protected $signature = 'rba:send-h5-reminders';

    protected $description = 'Mengirim pengingat H-5 SPP bulanan yang berstatus Belum Lunas (idempoten)';

    public function handle(SppGenerationService $sppService): int
    {
        $sent = $sppService->sendH5Reminders();
        $this->info("Pengingat H-5 selesai: {$sent} email diproses.");

        return self::SUCCESS;
    }
}
