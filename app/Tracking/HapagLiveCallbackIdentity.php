<?php

namespace App\Tracking;

use Illuminate\Support\Facades\DB;

class HapagLiveCallbackIdentity
{
    public static function find(string $token): ?array
    {

        $subscriptions = DB::table('tracking_containers as c')
            ->join('tracking_shipments as s', 's.id', '=', 'c.tracking_shipment_id')
            ->join('carriers as k', 'k.id', '=', 's.carrier_id')
            ->where('k.connector', 'hapag-lloyd')
            ->whereNotNull('c.hapag_live_subscription_id')
            ->select('c.id as tracking_container_id', 'c.tracking_shipment_id', 'c.equipment_reference', 's.booking_reference')
            ->cursor();

        foreach ($subscriptions as $row) {

            if (hash_equals(HapagLiveCallback::token($row->booking_reference, $row->equipment_reference), $token)) {

                return (array) $row;

            }

        }

        return null;

    }
}
