<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VesselPosition extends Model
{
    use HasFactory;

    public const TYPE_LIVE_AIS = 'LIVE_AIS';
    public const TYPE_DELAYED_AIS = 'DELAYED_AIS';
    public const TYPE_SIMULATED = 'SIMULATED';

    public const VALIDITY_LIVE = 'LIVE';
    public const VALIDITY_DELAYED = 'DELAYED';
    public const VALIDITY_STALE = 'STALE';
    public const VALIDITY_SIMULATED = 'SIMULATED';
    public const VALIDITY_INVALID = 'INVALID';

    protected $fillable = [
        'vessel_id',
        'mmsi',
        'latitude',
        'longitude',
        'speed_knots',
        'heading_degrees',
        'course_degrees',
        'status',
        'nav_status',
        'source',
        'source_provider',
        'data_type',
        'validity_status',
        'recorded_at',
        'ais_timestamp',
        'received_at',
        'raw_metadata',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'speed_knots' => 'float',
        'heading_degrees' => 'float',
        'course_degrees' => 'float',
        'recorded_at' => 'datetime',
        'ais_timestamp' => 'datetime',
        'received_at' => 'datetime',
        'raw_metadata' => 'array',
    ];

    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class);
    }
}
