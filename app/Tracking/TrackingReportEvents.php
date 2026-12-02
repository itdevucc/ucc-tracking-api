<?php

namespace App\Tracking;

use Illuminate\Support\Collection;

class TrackingReportEvents
{
    /** Keep all events in the response; these are only report selections. */
    public static function summarize(Collection $events): array
    {

        $dated = $events->filter(fn ($event) => $event->event_date_time !== null)
            ->sortBy(fn ($event) => [$event->event_date_time->getTimestamp(), (int) $event->id]);

        $actual = $dated->where('event_classifier_code', 'ACT');

        $movements = $actual->isNotEmpty() ? $actual : $dated;

        return [
            'first_event' => $movements->first(),
            'last_event' => $movements->last(),
            'departure_events_by_port' => self::byPort($dated, ['DEPA', 'LOAD'], false),
            'arrival_events_by_port' => self::byPort($dated, ['ARRI', 'DISC'], true),
        ];

    }

    private static function byPort(Collection $events, array $codes, bool $arrival): Collection
    {

        $origin = $arrival ? null : TrackingEventSchedule::select($events, $codes, false)?->location?->un_location_code;

        return $events->filter(fn ($event) => in_array($event->event_code, $codes, true)
                && filled($event->location?->un_location_code)
                && (strtoupper((string) $event->transportCall?->mode_of_transport) === 'VESSEL'
                    || strtoupper((string) $event->transportCall?->mode_of_transport) === '1'
                    || ! filled($event->transportCall?->mode_of_transport)))
            ->groupBy(fn ($event) => strtoupper(trim($event->location->un_location_code)))
            ->map(function ($matches, $port) use ($arrival, $origin) {

                $actual = $matches->where('event_classifier_code', 'ACT');

                $estimated = $matches->where('event_classifier_code', 'EST');

                $matches = $actual->isNotEmpty() ? $actual : ($estimated->isNotEmpty() ? $estimated : $matches);

                if (! $arrival && $matches->where('event_code', 'DEPA')->isNotEmpty()) {

                    $matches = $matches->where('event_code', 'DEPA');

                }

                return ! $arrival && $port === strtoupper(trim((string) $origin)) ? $matches->first() : $matches->last();

            });

    }
}
