<?php

use App\Console\Commands\SimulateAisTelemetryCommand;
use App\Console\Commands\SyncOpenWatersAisCommand;
use App\Console\Commands\SyncPortCallsCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Synchronize live/recent AIS positions from Open Waters AIS every 5 minutes (when enabled)
Schedule::command(SyncOpenWatersAisCommand::class)
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Synchronize historical port calls from AIS Trail every 30 minutes to stay well within Free Tier 500 credits/month
Schedule::command(SyncPortCallsCommand::class)
    ->everyThirtyMinutes()
    ->withoutOverlapping();

// Optional fallback simulated AIS telemetry (only triggered manually or if explicitly invoked)
Schedule::command(SimulateAisTelemetryCommand::class)
    ->everyFifteenMinutes()
    ->when(fn () => ! config('services.open_waters_ais.enabled', false));
