<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('vessel_data_sources', function (Blueprint $table) {
            $table->id();
            $table->string('provider_key', 50)->unique();
            $table->string('name', 120);
            $table->string('data_category', 50); // VESSEL_POSITION, PORT_CALLS, SIMULATED_TELEMETRY
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_free_tier')->default(true);
            $table->string('status', 40)->default('CONFIGURED'); // CONNECTED, CONFIGURED, RATE_LIMITED, OUT_OF_CREDITS, ERROR, DISABLED, SIMULATED
            $table->string('rate_limit_description', 150)->nullable();
            $table->unsignedInteger('monthly_credit_limit')->nullable();
            $table->unsignedInteger('credits_used_this_month')->default(0);
            $table->unsignedInteger('credits_remaining')->nullable();
            $table->timestamp('credit_reset_at')->nullable();
            $table->unsignedInteger('requests_count')->default(0);
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->text('last_error')->nullable();
            $table->text('limitations_note')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vessel_data_sources');
    }
};
