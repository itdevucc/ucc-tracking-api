<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Tracking\HapagLiveCallback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HapagLiveCallbackController extends Controller
{
    public function __invoke(Request $request, HapagLiveEventController $events): JsonResponse
    {

        $body = $request->json()->all();

        $event = $body['event'] ?? $body;

        $booking = $request->query('booking');

        $key = $request->query('key');

        $equipment = data_get($event, 'payload.equipmentReference');

        abort_unless(
            filled(config('tracking.hapag_live.callback_secret'))
                && is_string($booking) && is_string($key) && is_string($equipment)
                && hash_equals(HapagLiveCallback::key($booking, $equipment), $key),
            403,
        );

        $request->merge(['booking_db' => $booking, 'event' => $event]);

        return $events($request);

    }
}
