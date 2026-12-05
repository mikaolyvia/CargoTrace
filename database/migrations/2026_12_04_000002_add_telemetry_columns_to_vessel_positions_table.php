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
        Schema::table('vessel_positions', function (Blueprint $table) {
            $table->string('mmsi', 20)->nullable()->after('vessel_id');
            $table->decimal('course_degrees', 5, 2)->nullable()->after('heading_degrees');
            $table->string('nav_status', 60)->nullable()->after('status');
            $table->string('source_provider', 60)->default('AIS_SIMULATOR')->after('source');
            $table->string('data_type', 30)->default('SIMULATED')->after('source_provider');
            $table->string('validity_status', 30)->default('SIMULATED')->after('data_type');
            $table->timestamp('ais_timestamp')->nullable()->after('recorded_at');
            $table->timestamp('received_at')->nullable()->after('ais_timestamp');
            $table->json('raw_metadata')->nullable()->after('received_at');

            $table->index('mmsi');
            $table->index('data_type');
            $table->index('recorded_at');
            $table->index('ais_timestamp');
            $table->index(['vessel_id', 'ais_timestamp']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vessel_positions', function (Blueprint $table) {
            $table->dropIndex(['mmsi']);
            $table->dropIndex(['data_type']);
            $table->dropIndex(['recorded_at']);
            $table->dropIndex(['ais_timestamp']);
            $table->dropIndex(['vessel_id', 'ais_timestamp']);
            $table->dropColumn([
                'mmsi',
                'course_degrees',
                'nav_status',
                'source_provider',
                'data_type',
                'validity_status',
                'ais_timestamp',
                'received_at',
                'raw_metadata',
            ]);
        });
    }
};
