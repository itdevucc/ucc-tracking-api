<?php

namespace App\Http\Resources;

use App\Tracking\ContainerBlLinks;
use App\Tracking\DcsaEventFields;
use App\Tracking\TrackingEventSchedule;
use App\Tracking\TrackingReportEvents;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrackingContainerResource extends JsonResource
{
    public function toArray(Request $request): array
    {

        $events = $this->events->sortBy('event_date_time')->values();

        $departure = TrackingEventSchedule::select($events, ['LOAD', 'DEPA'], false);

        $arrival = TrackingEventSchedule::select($events, ['ARRI', 'DISC'], true);

        $documents = $events->flatMap(fn ($event) => DcsaEventFields::transportDocuments(['references' => $event->references ?? []]))->unique()->sort()->values();

        $blNumbers = $this->resource->relationLoaded('bls') ? $this->bls->pluck('bl_number') : collect();

        if ($blNumbers->isEmpty()) {

            // Direct queries and bookings awaiting recovery only have event references.
            $blNumbers = $events->whereStrict('tracking_container_id', $this->id)
                ->flatMap(fn ($event) => ContainerBlLinks::documents([
                    'references' => $event->references ?? [],
                    'documentTypeCode' => $event->document_type_code,
                    'documentID' => $event->document_id,
                ]));

        }

        $reportEvents = TrackingReportEvents::summarize($events);

        $serialize = fn ($event) => $event ? (new TrackingEventResource($event))->resolve($request) : null;

        return [
            'id' => $this->id,
            'shipment_id' => $this->tracking_shipment_id,
            'container_number' => $this->equipment_reference,
            'bl_numbers' => $blNumbers->uniqueStrict()->sort(SORT_STRING)->values()->all(),
            'transport_document_reference' => $documents->isEmpty() ? null : $documents->implode(', '),
            'iso_code' => $this->iso_equipment_code,
            'has_hapag_live' => filled($this->hapag_live_subscription_id),
            'status' => $events->last()?->canonical_status ?? $this->canonical_status,
            'event_count' => $events->count(),
            'equipment_type' => $this->iso_equipment_code,
            'first_event' => $events->first() ? (new TrackingEventResource($events->first()))->resolve($request) : null,
            'departure_event' => $departure ? (new TrackingEventResource($departure))->resolve($request) : null,
            'arrival_event' => $arrival ? (new TrackingEventResource($arrival))->resolve($request) : null,
            'last_event' => $events->last() ? (new TrackingEventResource($events->last()))->resolve($request) : null,
            'events' => TrackingEventResource::collection($events)->resolve($request),
            'report_events' => [
                'first_event' => $serialize($reportEvents['first_event']),
                'last_event' => $serialize($reportEvents['last_event']),
                // Includes POL, every transshipment port and POD, without relying on map coordinates.
                'departure_events_by_port' => (object) $reportEvents['departure_events_by_port']->map($serialize)->all(),
                'arrival_events_by_port' => (object) $reportEvents['arrival_events_by_port']->map($serialize)->all(),
            ],
        ];

    }
}
