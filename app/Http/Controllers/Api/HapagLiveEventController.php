<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TrackingShipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class HapagLiveEventController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {

        $data = $request->validate($this->rules());

        return $this->store($data['booking_db'], $data['event']['payload']['equipmentReference'], [[$data['event'], $request->json()->all()]]);

    }

    public function storeBatch(string $booking, string $equipment, array $events): JsonResponse
    {

        if (! $events) {

            return response()->json(['message' => 'Se requiere al menos un evento.'], 422);

        }

        $records = [];

        foreach ($events as $event) {

            $record = ['booking_db' => $booking, 'event' => $event];

            $data = Validator::make($record, $this->rules())->validate();

            $records[] = [$data['event'], $record];

        }

        return $this->store($booking, $equipment, $records);

    }

    private function rules(): array
    {

        return [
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
        ];

    }

    private function store(string $booking, string $equipment, array $records): JsonResponse
    {

        $shipment = TrackingShipment::query()
            ->where('booking_reference', $booking)
            ->whereHas('carrier', fn ($query) => $query->where('connector', 'hapag-lloyd'))
            ->first();

        $container = $shipment?->containers()
            ->where('equipment_reference', strtoupper(trim($equipment)))
            ->whereNotNull('hapag_live_subscription_id')
            ->first();

        if (! $container) {

            return response()->json(['message' => 'No se encontró una suscripción para el booking y contenedor indicados.'], 404);

        }

        // Delayed callbacks may still contain valid measurements from the trip.
        if ($shipment->tracking_completed_at) {

            $records = array_filter($records, fn ($record) => Carbon::parse($record[0]['payload']['eventDateTime'])->lte($shipment->tracking_completed_at)
            );

            if (! $records) {

                return response()->json(['status' => 'tracking_completed'], 202);

            }

        }

        $created = DB::transaction(function () use ($records, $container) {

            $created = false;

            foreach ($records as [$event, $record]) {

                $payload = $event['payload'];

                $inserted = DB::table('hapag_live_events')->insertOrIgnore([
                    'tracking_container_id' => $container->id,
                    'event_id' => $event['metadata']['eventID'],
                    'received_at' => now()->utc()->format('Y-m-d H:i:s'),
                    'payload' => json_encode($record, JSON_THROW_ON_ERROR),
                ]);

                if ($inserted === 0) {

                    continue;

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

                $created = true;

            }

            return $created;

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
