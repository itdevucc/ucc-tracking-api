<?php

namespace App\Tracking;

use App\Models\TrackingContainer;
use Illuminate\Support\Facades\DB;

class ContainerBlLinks
{
    public static function documents(array $event): array
    {

        $documents = DcsaEventFields::transportDocuments($event);

        if (in_array(strtoupper($event['documentTypeCode'] ?? ''), ['BOL', 'BL', 'TRD'], true)
            && filled($event['documentID'] ?? null)) {

            $documents[] = $event['documentID'];

        }

        return array_unique(array_filter(array_map('trim', $documents), 'strlen'));

    }

    // Call while holding the shipment lock. These are observations, not active-status flags.
    public static function record(TrackingContainer $container, array $event, string $seen, ?string $first = null): void
    {

        $first = min($first ?? $seen, $seen);

        foreach (self::documents($event) as $number) {

            $bl = \App\Models\TrackingBl::firstOrCreate([
                'tracking_shipment_id' => $container->tracking_shipment_id,
                'bl_number' => $number,
            ]);

            $key = [
                'tracking_shipment_id' => $container->tracking_shipment_id,
                'tracking_container_id' => $container->id,
                'tracking_bl_id' => $bl->id,
            ];

            $link = DB::table('tracking_container_bl')->where($key);

            $previous = $link->first();

            if (! $previous) {

                $link->insert($key + ['first_seen_at' => $first, 'last_seen_at' => $seen]);

            } elseif ($first < $previous->first_seen_at || $seen > $previous->last_seen_at) {

                $link->update([
                    'first_seen_at' => min($first, $previous->first_seen_at),
                    'last_seen_at' => max($seen, $previous->last_seen_at),
                ]);

            }

        }

    }
}
