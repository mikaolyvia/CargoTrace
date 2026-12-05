<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortCall extends Model
{
    use HasFactory;

    public const EVENT_ARRIVAL = 'ARRIVAL';
    public const EVENT_DEPARTURE = 'DEPARTURE';
    public const EVENT_CALL = 'CALL';

    protected $fillable = [
        'vessel_id',
        'port_id',
        'mmsi',
        'imo_number',
        'vessel_name',
        'port_name',
        'port_locode',
        'external_port_id',
        'event_type',
        'arrival_time',
        'departure_time',
        'previous_port_name',
        'previous_port_locode',
        'next_port_name',
        'next_port_locode',
        'draught_meters',
        'status',
        'source_provider',
        'is_historical',
        'event_hash',
        'fetched_at',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'arrival_time' => 'datetime',
            'departure_time' => 'datetime',
            'fetched_at' => 'datetime',
            'draught_meters' => 'float',
            'is_historical' => 'boolean',
            'raw_payload' => 'array',
        ];
    }

    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class);
    }

    public function port(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'port_id');
    }

    /**
     * Build a deterministic deduplication hash for a port call record.
     */
    public static function buildEventHash(array $attributes): string
    {
        $parts = [
            strtoupper((string) ($attributes['source_provider'] ?? 'AIS_TRAIL')),
            (string) ($attributes['mmsi'] ?? $attributes['imo_number'] ?? $attributes['vessel_name'] ?? 'UNKNOWN'),
            strtoupper((string) ($attributes['port_locode'] ?? $attributes['external_port_id'] ?? $attributes['port_name'] ?? '')),
            strtoupper((string) ($attributes['event_type'] ?? 'CALL')),
            (string) ($attributes['arrival_time'] ?? ''),
            (string) ($attributes['departure_time'] ?? ''),
        ];

        return hash('sha256', implode('|', $parts));
    }
}
