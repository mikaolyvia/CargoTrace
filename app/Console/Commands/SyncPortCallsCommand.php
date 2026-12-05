<?php

namespace App\Console\Commands;

use App\Models\Location;
use App\Services\PortCallService;
use Illuminate\Console\Command;

class SyncPortCallsCommand extends Command
{
    protected $signature = 'ais:sync-port-calls {--port= : Specific UN/LOCODE or Location code (e.g., IDTPP, IDJKT, NLRTM)} {--fresh : Bypass local cache}';
    protected $description = 'Synchronize historical port call arrivals and departures from AIS Trail API.';

    public function handle(PortCallService $portCallService): int
    {
        $portCode = $this->option('port');
        $fresh = (bool) $this->option('fresh');

        if ($portCode) {
            $upper = strtoupper((string) $portCode);
            $port = Location::where('type', 'PORT')
                ->where(fn ($q) => $q->where('code', $upper)->orWhere('unlocode', $upper))
                ->first();

            if (! $port) {
                $this->error("Pelabuhan dengan kode [{$upper}] tidak ditemukan.");
                return Command::FAILURE;
            }

            $res = $portCallService->syncPortCallsForLocation($port, null, null, 'any', $fresh);
            $this->info(($res['success'] ? 'OK: ' : 'WARN: ') . ($res['error'] ?? "{$port->name}: {$res['stored']} stored, {$res['duplicates']} duplicates."));
            return $res['success'] ? Command::SUCCESS : Command::FAILURE;
        }

        $results = $portCallService->syncPriorityPorts($fresh);
        foreach ($results as $code => $res) {
            $msg = $res['error'] ?? "{$res['stored']} stored, {$res['duplicates']} duplicates";
            $this->line("[{$code}] " . ($res['success'] ? 'OK' : 'SKIP/WARN') . " - {$msg}");
        }

        return Command::SUCCESS;
    }
}
