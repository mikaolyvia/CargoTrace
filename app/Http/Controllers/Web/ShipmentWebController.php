<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\User;
use App\Services\AuditService;
use App\Services\ShipmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ShipmentWebController extends Controller
{
    public function __construct(
        protected ShipmentService $shipmentService,
        protected AuditService $auditService
    ) {}

    /**
     * Store a newly created shipment via Web Dashboard modal.
     * Allowed for: ADMIN and OPERATOR.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user || (! $user->isAdmin() && ! $user->isOperator())) {
            abort(403, 'Hanya Administrator dan Logistics Operator yang memiliki izin mendaftarkan kargo baru.');
        }

        $validated = $request->validate([
            'customer_id' => ['required', 'exists:users,id'],
            'carrier_id' => ['required', 'exists:carriers,id'],
            'origin_id' => ['required', 'exists:locations,id', 'different:destination_id'],
            'destination_id' => ['required', 'exists:locations,id'],
            'cargo_type' => ['required', 'in:GENERAL,REEFER,HAZMAT,FRAGILE,OVERSIZED'],
            'expected_departure' => ['required', 'date'],
            'expected_arrival' => ['required', 'date', 'after:expected_departure'],
            'item_name' => ['required', 'string', 'max:255'],
            'quantity' => ['required', 'integer', 'min:1'],
            'weight_kg' => ['required', 'numeric', 'min:0.1'],
            'declared_value' => ['nullable', 'numeric', 'min:0'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
        ]);

        $payload = [
            'customer_id' => $validated['customer_id'],
            'carrier_id' => $validated['carrier_id'],
            'origin_id' => $validated['origin_id'],
            'destination_id' => $validated['destination_id'],
            'cargo_type' => $validated['cargo_type'],
            'expected_departure' => $validated['expected_departure'],
            'expected_arrival' => $validated['expected_arrival'],
            'items' => [
                [
                    'item_name' => $validated['item_name'],
                    'quantity' => (int) $validated['quantity'],
                    'weight_kg' => (float) $validated['weight_kg'],
                ],
            ],
        ];

        try {
            $shipment = $this->shipmentService->createShipment($payload, $user);

            if (! empty($validated['customer_phone'])) {
                User::where('id', $validated['customer_id'])->update(['phone' => $validated['customer_phone']]);
            }

            if (! empty($validated['declared_value'])) {
                $shipment->update(['total_declared_value' => (float) $validated['declared_value']]);
            }

            return redirect()->route('dashboard')
                ->with('success', "Kargo {$shipment->shipment_number} berhasil didaftarkan ke dalam sistem!");
        } catch (\Throwable $e) {
            return redirect()->route('dashboard')
                ->with('error', 'Gagal mendaftarkan kargo: ' . $e->getMessage());
        }
    }

    /**
     * Remove the specified shipment (Soft-Delete).
     * Allowed for: HANYA ADMINISTRATOR.
     */
    public function destroy(Request $request, Shipment $shipment): RedirectResponse
    {
        Gate::authorize('delete', $shipment);

        $shipmentNumber = $shipment->shipment_number;
        $actor = $request->user();

        // 1. Audit log before soft delete
        $this->auditService->log('SHIPMENT_DELETED', $shipment, [
            'shipment_number' => $shipmentNumber,
            'current_status' => $shipment->current_status,
            'customer_id' => $shipment->customer_id,
        ], null, $actor);

        // 2. Perform soft delete
        $shipment->delete();

        return redirect()->route('dashboard')
            ->with('success', "Pengiriman kargo {$shipmentNumber} berhasil dihapus (Soft-Delete) oleh Administrator.");
    }
}
