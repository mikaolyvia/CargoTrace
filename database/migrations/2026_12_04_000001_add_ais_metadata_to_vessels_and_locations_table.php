<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('vessels', function (Blueprint $table) {
            $table->decimal('last_course_degrees', 5, 2)->nullable()->after('last_heading_degrees');
            $table->string('last_data_source', 60)->nullable()->default('AIS_SIMULATOR')->after('last_position_at');
            $table->string('last_data_type', 30)->nullable()->default('SIMULATED')->after('last_data_source');
            $table->string('last_validity_status', 30)->nullable()->default('SIMULATED')->after('last_data_type');
            $table->timestamp('last_ais_timestamp')->nullable()->after('last_validity_status');
            $table->timestamp('last_received_at')->nullable()->after('last_ais_timestamp');

            $table->index('last_data_type');
            $table->index('last_ais_timestamp');
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->string('unlocode', 10)->nullable()->after('code')->index();
            $table->string('ais_trail_port_id', 50)->nullable()->after('unlocode')->index();
        });

        // Backfill official UN/LOCODE for existing priority ports if already seeded
        DB::table('locations')->where('code', 'IDJKT')->update(['unlocode' => 'IDTPP']);
        DB::table('locations')->where('code', 'NLRTM')->update(['unlocode' => 'NLRTM']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vessels', function (Blueprint $table) {
            $table->dropIndex(['last_data_type']);
            $table->dropIndex(['last_ais_timestamp']);
            $table->dropColumn([
                'last_course_degrees',
                'last_data_source',
                'last_data_type',
                'last_validity_status',
                'last_ais_timestamp',
                'last_received_at',
            ]);
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->dropIndex(['unlocode']);
            $table->dropIndex(['ais_trail_port_id']);
            $table->dropColumn(['unlocode', 'ais_trail_port_id']);
        });
    }
};
