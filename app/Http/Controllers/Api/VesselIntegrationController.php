<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Vessel;
use App\Models\VesselDataSource;
use App\Services\OpenWatersAisService;
use App\Services\PortCallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class VesselIntegrationController extends Controller
{
    public function __construct(
        protected OpenWatersAisService $openWatersAisService,
        protected PortCallService $portCallService
    ) {}

    /**
     * Ingest AIS vessel position updates (from Python AIS Collector or Open Waters AIS).
     */
    public function updatePosition(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'imo_number' => 'nullable|string|max:20|required_without:mmsi',
            'mmsi' => ['nullable', 'string', 'regex:/^[2-7]\d{8}$/', 'required_without:imo_number'],
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'speed_knots' => 'nullable|numeric|min:0|max:60',
            'heading_degrees' => 'nullable|numeric|between:0,360',
            'course_degrees' => 'nullable|numeric|between:0,360',
            'status' => 'nullable|string|max:50',
            'nav_status' => 'nullable|string|max:60',
            'source' => 'nullable|string|max:60',
            'source_provider' => 'nullable|string|max:60',
            'ais_timestamp' => 'nullable|date',
            'recorded_at' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi data posisi kapal gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $result = $this->openWatersAisService->ingestPositionPayload(
            $validator->validated(),
            $request->user(),
            true
        );

        if ($result['status'] === 'not_found') {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
            ], 404);
        }

        if ($result['status'] === 'invalid') {
            return response()->json([
                'success' => false,
                'message' => $result['message'],
            ], 422);
        }

        if ($result['status'] === 'duplicate') {
            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'data' => [
                    'vessel_id' => $result['vessel']?->id,
                    'imo_number' => $result['vessel']?->imo_number,
                    'mmsi' => $result['vessel']?->mmsi,
                    'is_duplicate' => true,
                ],
            ], 200);
        }

        $position = $result['position'];
        $vessel = $result['vessel'];

        return response()->json([
            'success' => true,
            'message' => 'Posisi kapal berhasil diperbarui secara otomatis.',
            'data' => [
                'position_id' => $position->id,
                'vessel_id' => $vessel->id,
                'vessel_name' => $vessel->name,
                'imo_number' => $vessel->imo_number,
                'mmsi' => $vessel->mmsi,
                'latitude' => $position->latitude,
                'longitude' => $position->longitude,
                'speed_knots' => $position->speed_knots,
                'heading_degrees' => $position->heading_degrees,
                'course_degrees' => $position->course_degrees,
                'source_provider' => $position->source_provider,
                'data_type' => $position->data_type,
                'validity_status' => $position->validity_status,
                'ais_timestamp' => $position->ais_timestamp?->toIso8601String(),
                'received_at' => $position->received_at?->toIso8601String(),
                'recorded_at' => $position->recorded_at?->toIso8601String(),
                'propagated_shipments' => $result['propagated_shipments'],
            ],
        ], 201);
    }

    /**
     * Trigger on-demand Open Waters AIS synchronization (Admin/Operator only).
     */
    public function syncOpenWatersAis(Request $request): JsonResponse
    {
        $summary = $this->openWatersAisService->syncFleetPositions(
            $request->user(),
            $request->boolean('fresh', false)
        );

        $statusCode = $summary['status'] === 'ERROR' ? 502 : 200;

        return response()->json([
            'success' => $summary['status'] !== 'ERROR',
            'message' => $summary['message'],
            'data' => $summary,
        ], $statusCode);
    }

    /**
     * Trigger on-demand AIS Trail port calls synchronization (Admin/Operator only).
     */
    public function syncPortCalls(Request $request): JsonResponse
    {
        $portId = $request->input('port_id');
        $vesselId = $request->input('vessel_id');
        $bypassCache = $request->boolean('fresh', false);

        if ($portId) {
            $port = Location::where('type', 'PORT')->findOrFail($portId);
            $result = $this->portCallService->syncPortCallsForLocation($port, null, null, 'any', $bypassCache);

            return response()->json([
                'success' => $result['success'],
                'message' => $result['error'] ?? "Sinkronisasi port calls {$port->name} selesai ({$result['stored']} baru).",
                'data' => $result,
            ], $result['success'] ? 200 : 502);
        }

        if ($vesselId) {
            $vessel = Vessel::findOrFail($vesselId);
            $result = $this->portCallService->syncPortCallsForVessel($vessel, $bypassCache);

            return response()->json([
                'success' => $result['success'],
                'message' => $result['error'] ?? "Sinkronisasi port calls {$vessel->name} selesai ({$result['stored']} baru).",
                'data' => $result,
            ], $result['success'] ? 200 : 502);
        }

        $results = $this->portCallService->syncPriorityPorts($bypassCache);

        return response()->json([
            'success' => true,
            'message' => 'Sinkronisasi pelabuhan prioritas (Tanjung Priok & Rotterdam) selesai dijalankan.',
            'data' => $results,
        ], 200);
    }

    /**
     * Return registered data source health & rate/credit limits without exposing any secrets.
     */
    public function dataSources(): JsonResponse
    {
        $sources = VesselDataSource::orderBy('provider_key')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'sources' => $sources,
                'ais_trail_limitations' => $this->portCallService->getFreeTierLimitations(),
            ],
        ], 200);
    }
}
