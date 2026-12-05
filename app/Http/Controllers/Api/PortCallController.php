<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PortCall;
use App\Services\PortCallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PortCallController extends Controller
{
    public function __construct(
        protected PortCallService $portCallService
    ) {}

    /**
     * List synced port calls (arrivals & departures), strictly scoped for Customer role.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = PortCall::with(['vessel:id,name,imo_number,mmsi', 'port:id,code,unlocode,name,city,country']);

        // Multi-tenant Customer isolation (Anti-IDOR): only port calls for vessels carrying customer's shipments
        if ($user && $user->isCustomer()) {
            $query->where(function ($q) use ($user) {
                $q->whereHas('vessel.shipments', fn ($sq) => $sq->where('customer_id', $user->id))
                  ->orWhereHas('port.originShipments', fn ($sq) => $sq->where('customer_id', $user->id))
                  ->orWhereHas('port.destinationShipments', fn ($sq) => $sq->where('customer_id', $user->id));
            });
        }

        if ($request->filled('port_id')) {
            $query->where('port_id', $request->query('port_id'));
        }

        if ($request->filled('vessel_id')) {
            $query->where('vessel_id', $request->query('vessel_id'));
        }

        if ($request->filled('mmsi')) {
            $query->where('mmsi', trim((string) $request->query('mmsi')));
        }

        if ($request->filled('event_type')) {
            $query->where('event_type', strtoupper((string) $request->query('event_type')));
        }

        if ($request->filled('port_locode')) {
            $query->where('port_locode', strtoupper((string) $request->query('port_locode')));
        }

        $calls = $query->orderByDesc('arrival_time')
            ->orderByDesc('departure_time')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $calls,
            'limitations' => $this->portCallService->getFreeTierLimitations(),
        ], 200);
    }
}
