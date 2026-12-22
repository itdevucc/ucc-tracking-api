<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TrackingShipmentResource;
use App\Models\TrackingShipment;
use App\Tracking\CarrierTrackingAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrackingController extends Controller
{
    public function hapagLiveBookings(Request $request): JsonResponse
    {

        $input = $request->validate([
            'bookings' => ['required', 'array', 'max:1500'],
            'bookings.*' => ['required', 'string', 'max:100'],
        ]);

        $numbers = TrackingShipment::query()
            ->whereIn('booking_reference', $input['bookings'])
            ->whereRelation('carrier', 'connector', 'hapag-lloyd')
            ->whereHas('containers', fn ($query) => $query->where('hapag_live_subscription_id', '<>', ''))
            ->distinct()->pluck('booking_reference');

        return response()->json(['data' => $numbers]);

    }

    /** Read stored tracking in bounded batches; never contact carriers from a report. */
    public function batch(Request $request): JsonResponse
    {

        $input = $request->validate([
            'bookings' => ['required', 'array', 'min:1', 'max:100'],
            'bookings.*.booking_number' => ['required', 'string', 'max:100'],
            'bookings.*.carrier' => ['required', 'string', 'max:10'],
        ]);

        $bookings = collect($input['bookings'])->unique(fn ($item) => strtoupper($item['carrier']).'|'.$item['booking_number']);

        $shipments = TrackingShipment::query()
            ->where(function ($query) use ($bookings) {

                foreach ($bookings as $item) {

                    $query->orWhere(fn ($query) => $query
                        ->where('booking_reference', $item['booking_number'])
                        ->whereHas('carrier', fn ($query) => $query->where('scac', strtoupper($item['carrier']))));

                }

            })
            ->with([
                'carrier',
                'containers.bls',
                'containers.events.location.catalog',
                'containers.events.transportCall.location.catalog',
                'events.location.catalog',
                'events.transportCall.location.catalog',
            ])
            ->orderByDesc('last_synced_at')->orderByDesc('id')->get()
            ->unique(fn ($shipment) => strtoupper($shipment->carrier->scac).'|'.$shipment->booking_reference);

        $data = new \stdClass;

        foreach ($shipments as $shipment) {

            $booking = (string) $shipment->booking_reference;

            $carrier = strtoupper($shipment->carrier->scac);

            $data->{$booking} ??= new \stdClass;

            $data->{$booking}->{$carrier} = (new TrackingShipmentResource($shipment))->resolve($request);

        }

        return response()->json(['status' => 200, 'data' => $data])
            ->header('Cache-Control', 'no-store, private');

    }

    public function show(Request $request, string $booking, CarrierTrackingAvailability $availability): JsonResponse
    {

        $filters = $request->validate([
            'carrier' => ['sometimes', 'string', 'max:10'],
        ]);

        $shipment = TrackingShipment::query()
            ->where('booking_reference', $booking)
            ->when(
                $filters['carrier'] ?? null,
                fn ($query, $carrier) => $query->whereHas(
                    'carrier',
                    fn ($query) => $query->where('scac', strtoupper($carrier)),
                ),
            )
            ->with([
                'carrier',
                'containers.bls',
                'containers.events.location.catalog',
                'containers.events.transportCall.location.catalog',
                'events.location.catalog',
                'events.transportCall.location.catalog',
            ])
            ->orderByDesc('last_synced_at')
            ->first();

        if (! $shipment) {

            return response()->json([
                'status' => 404,
                'message' => 'No se encontró tracking para el booking indicado.',
                'data' => null,
            ], 404);

        }

        $availability->markAvailable($shipment);

        return response()->json([
            'status' => 200,
            'data' => (new TrackingShipmentResource($shipment))->resolve($request),
        ])->header('Cache-Control', 'no-store, private');

    }
}
