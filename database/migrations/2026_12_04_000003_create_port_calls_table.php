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
        Schema::create('port_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vessel_id')->nullable()->constrained('vessels')->nullOnDelete();
            $table->foreignId('port_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('mmsi', 20)->nullable();
            $table->string('imo_number', 20)->nullable();
            $table->string('vessel_name', 150)->nullable();
            $table->string('port_name', 150);
            $table->string('port_locode', 10)->nullable();
            $table->string('external_port_id', 50)->nullable();
            $table->string('event_type', 30)->default('CALL'); // ARRIVAL, DEPARTURE, CALL
            $table->timestamp('arrival_time')->nullable();
            $table->timestamp('departure_time')->nullable();
            $table->string('previous_port_name', 150)->nullable();
            $table->string('previous_port_locode', 10)->nullable();
            $table->string('next_port_name', 150)->nullable();
            $table->string('next_port_locode', 10)->nullable();
            $table->decimal('draught_meters', 5, 2)->nullable();
            $table->string('status', 40)->default('HISTORICAL'); // IN_PORT, DEPARTED, ARRIVED, HISTORICAL
            $table->string('source_provider', 50)->default('AIS_TRAIL');
            $table->boolean('is_historical')->default(true);
            $table->string('event_hash', 64)->unique();
            $table->timestamp('fetched_at')->useCurrent();
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->index('mmsi');
            $table->index('imo_number');
            $table->index('port_locode');
            $table->index('external_port_id');
            $table->index('arrival_time');
            $table->index('departure_time');
            $table->index(['port_id', 'arrival_time']);
            $table->index(['vessel_id', 'arrival_time']);
            $table->index(['mmsi', 'arrival_time']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('port_calls');
    }
};
