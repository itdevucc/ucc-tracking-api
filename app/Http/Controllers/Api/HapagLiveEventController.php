<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TrackingShipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class HapagLiveEventController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {

        $data = $request->validate([
            'booking_db' => ['required', 'string', 'max:100'],
            'event.metadata.eventID' => ['required', 'string', 'max:191'],
            'event.metadata.eventType' => ['required', 'in:REEFER'],
            'event.payload.equipmentReference' => ['required', 'string', 'max:20'],
            'event.payload.eventDateTime' => ['required', 'date', 'regex:/(?:Z|[+-][0-9]{2}:[0-9]{2})$/'],
            'event.payload.reeferEventTypeCode' => ['required', 'string'],
            'event.payload.measurements.temperatureUnit' => ['required_with:event.payload.measurements.returnAir,event.payload.measurements.supplyAir,event.payload.measurements.ambientTemperature', 'in:CEL,FAH'],
            'event.payload.measurements.returnAir' => ['nullable', 'numeric', 'between:-999,999'],
            'event.payload.measurements.supplyAir' => ['nullable', 'numeric', 'between:-999,999'],
            'event.payload.measurements.ambientTemperature' => ['nullable', 'numeric', 'between:-999,999'],
            'event.payload.measurements.power' => ['nullable', 'string', 'max:32'],
            'event.payload.setpoints.temperature' => ['nullable', 'numeric', 'between:-999,999'],
            'event.payload.setpoints.temperatureUnit' => ['required_with:event.payload.setpoints.temperature', 'in:CEL,FAH'],
            'event.payload.geoLocation.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'event.payload.geoLocation.longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $payload = $data['event']['payload'];

        $shipment = TrackingShipment::query()
            ->where('booking_reference', $data['booking_db'])
            ->whereHas('carrier', fn ($query) => $query->where('connector', 'hapag-lloyd'))
            ->first();

        $container = $shipment?->containers()
            ->where('equipment_reference', strtoupper(trim($payload['equipmentReference'])))
            ->whereNotNull('hapag_live_subscription_id')
            ->first();

        if (! $container) {

            return response()->json(['message' => 'No se encontró una suscripción para el booking y contenedor indicados.'], 404);

        }

        $created = DB::transaction(function () use ($request, $data, $payload, $container) {

            $inserted = DB::table('hapag_live_events')->insertOrIgnore([
                'tracking_container_id' => $container->id,
                'event_id' => $data['event']['metadata']['eventID'],
                'received_at' => now()->utc()->format('Y-m-d H:i:s'),
                'payload' => json_encode($request->json()->all(), JSON_THROW_ON_ERROR),
            ]);

            if ($inserted === 0) {

                return false;

            }

            $measurements = $payload['measurements'] ?? [];

            if ($payload['reeferEventTypeCode'] === 'MEAS' && isset($measurements['returnAir'])) {

                $setpoints = $payload['setpoints'] ?? [];

                $unit = $measurements['temperatureUnit'];

                $container->temperatureReadings()->updateOrCreate(
                    ['measured_at' => Carbon::parse($payload['eventDateTime'])->utc()->format('Y-m-d H:i:s')],
                    [
                        'temperature_celsius' => $this->celsius($measurements['returnAir'], $unit),
                        'ambient_temperature_celsius' => $this->celsius($measurements['ambientTemperature'] ?? null, $unit),
                        'supply_air_celsius' => $this->celsius($measurements['supplyAir'] ?? null, $unit),
                        'setpoint_celsius' => $this->celsius($setpoints['temperature'] ?? null, $setpoints['temperatureUnit'] ?? null),
                        'power_status' => $measurements['power'] ?? null,
                        'latitude' => $payload['geoLocation']['latitude'] ?? null,
                        'longitude' => $payload['geoLocation']['longitude'] ?? null,
                    ],
                );

            }

            return true;

        });

        return response()->json(['status' => $created ? 'stored' : 'duplicate'], $created ? 201 : 200);

    }

    private function celsius(mixed $value, ?string $unit): ?float
    {

        if ($value === null) {

            return null;

        }

        return $unit === 'FAH' ? round(((float) $value - 32) * 5 / 9, 2) : (float) $value;

    }
}
