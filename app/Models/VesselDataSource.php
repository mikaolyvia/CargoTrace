<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VesselDataSource extends Model
{
    use HasFactory;

    public const PROVIDER_OPEN_WATERS_AIS = 'open_waters_ais';
    public const PROVIDER_AIS_TRAIL = 'ais_trail';
    public const PROVIDER_AIS_SIMULATOR = 'ais_simulator';

    protected $fillable = [
        'provider_key',
        'name',
        'data_category',
        'is_enabled',
        'is_free_tier',
        'status',
        'rate_limit_description',
        'monthly_credit_limit',
        'credits_used_this_month',
        'credits_remaining',
        'credit_reset_at',
        'requests_count',
        'last_sync_at',
        'last_success_at',
        'last_error',
        'limitations_note',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_free_tier' => 'boolean',
            'monthly_credit_limit' => 'integer',
            'credits_used_this_month' => 'integer',
            'credits_remaining' => 'integer',
            'requests_count' => 'integer',
            'credit_reset_at' => 'datetime',
            'last_sync_at' => 'datetime',
            'last_success_at' => 'datetime',
        ];
    }
}
