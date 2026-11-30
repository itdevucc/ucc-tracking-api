<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HapagLiveTemperatureReading;
use App\Models\TrackingContainer;
use App\Models\TrackingShipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HapagLiveTemperatureController extends Controller
{
    public function __invoke(Request $request, string $booking): JsonResponse
    {

        $filters = $request->validate([
            'container' => ['sometimes', 'required', 'string', 'max:20'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $shipment = TrackingShipment::query()
            ->where('booking_reference', $booking)
            ->whereHas('carrier', fn ($query) => $query->where('connector', 'hapag-lloyd'))
            ->first();

        if (! $shipment) {

            return $this->notFound('No se encontró el booking de Hapag-Lloyd.');

        }

        $containers = $shipment->containers()
            ->whereNotNull('hapag_live_subscription_id')
            ->when(isset($filters['container']), fn ($query) => $query->where('equipment_reference', strtoupper(trim($filters['container']))))
            ->with(['temperatureReadings' => fn ($query) => $query->latest('measured_at')->limit($filters['limit'] ?? 200)])
            ->orderBy('equipment_reference')
            ->get();

        if (isset($filters['container']) && $containers->isEmpty()) {

            return $this->notFound('No se encontró un contenedor inscrito en HL Live para este booking.');

        }

        return response()->json([
            'status' => 200,
            'data' => [
                'booking_reference' => $shipment->booking_reference,
                'containers' => $containers->map(fn (TrackingContainer $container) => $this->containerData($container)),
            ],
        ])->header('Cache-Control', 'no-store, private');

    }

    private function containerData(TrackingContainer $container): array
    {

        $readings = $container->temperatureReadings->map(fn (HapagLiveTemperatureReading $reading) => [
            'measured_at' => $reading->measured_at->toISOString(),
            'temperature_celsius' => $reading->temperature_celsius,
            'return_air_celsius' => $reading->temperature_celsius,
            'ambient_temperature_celsius' => $reading->ambient_temperature_celsius,
            'supply_air_celsius' => $reading->supply_air_celsius,
            'setpoint_celsius' => $reading->setpoint_celsius,
            'power_status' => $reading->power_status,
            'latitude' => $reading->latitude,
            'longitude' => $reading->longitude,
        ]);

        return [
            'container_number' => $container->equipment_reference,
            'status' => $readings->isEmpty() ? 'awaiting_first_reading' : 'available',
            'latest' => $readings->first(),
            'history' => $readings->reverse()->values(),
        ];

    }

    private function notFound(string $message): JsonResponse
    {

        return response()->json(['status' => 404, 'message' => $message, 'data' => null], 404);

    }
}
