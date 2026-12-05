<?php

namespace App\Providers;

use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Policies\ShipmentExceptionPolicy;
use App\Policies\ShipmentPolicy;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Shipment::class, ShipmentPolicy::class);
        Gate::policy(ShipmentException::class, ShipmentExceptionPolicy::class);

        // Force HTTPS in production and Vercel environments to prevent mixed content
        if (env('VERCEL') || !empty($_SERVER['VERCEL']) || env('APP_ENV') === 'production') {
            URL::forceScheme('https');
        }

        // Auto-configure SQLite database only when running on Vercel with sqlite and no external DB
        if (env('VERCEL') || !empty($_SERVER['VERCEL'])) {
            $dbConnection = config('database.default');
            $dbHost = env('DB_HOST');
            $dbUrl = env('DB_URL');
            $hasExternalDb = !empty($dbUrl) || (!empty($dbHost) && $dbHost !== '127.0.0.1' && $dbHost !== 'localhost');

            if (!$hasExternalDb && $dbConnection === 'sqlite') {
                $dbPath = '/tmp/database.sqlite';
                config([
                    'database.default' => 'sqlite',
                    'database.connections.sqlite.database' => $dbPath,
                ]);

                // Ensure tables and seeded users exist; if missing, auto-migrate and seed in /tmp
                try {
                    $hasUsers = Schema::connection('sqlite')->hasTable('users') &&
                                \Illuminate\Support\Facades\DB::connection('sqlite')->table('users')->count() > 0;
                    if (!$hasUsers) {
                        Artisan::call('migrate:fresh', ['--database' => 'sqlite', '--force' => true]);
                        Artisan::call('db:seed', ['--database' => 'sqlite', '--force' => true]);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Vercel SQLite auto-migrate error: ' . $e->getMessage());
                }
            }
        }
    }
}
