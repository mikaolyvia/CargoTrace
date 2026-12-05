<?php

namespace App\Console\Commands;

use App\Services\OpenWatersAisService;
use Illuminate\Console\Command;

class SyncOpenWatersAisCommand extends Command
{
    protected $signature = 'ais:sync-open-waters {--fresh : Bypass local response cache}';
    protected $description = 'Synchronize real-time vessel AIS positions from Open Waters AIS API (ais.openwaters.io).';

    public function handle(OpenWatersAisService $aisService): int
    {
        $summary = $aisService->syncFleetPositions(null, (bool) $this->option('fresh'));

        if ($summary['status'] === 'ERROR') {
            $this->warn($summary['message']);
            return Command::FAILURE;
        }

        $this->info($summary['message']);
        return Command::SUCCESS;
    }
}
