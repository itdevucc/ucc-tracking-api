<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Tracking\HapagLiveCallback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class HapagLiveCallbackController extends Controller
{
    public function __invoke(Request $request, HapagLiveEventController $events): JsonResponse
    {

        $body = $request->json()->all();

        $event = $body['event'] ?? $body;

        $booking = $request->query('booking');

        $key = $request->query('key');

        $equipment = data_get($event, 'payload.equipmentReference');

        $reason = match (true) {

            blank(config('tracking.hapag_live.callback_secret')) => 'missing_server_secret',
            ! is_string($booking) || $booking === '' => 'missing_booking',
            ! is_string($key) || $key === '' => 'missing_key',
            ! is_string($equipment) || $equipment === '' => 'missing_equipment',
            ! hash_equals(HapagLiveCallback::key($booking, $equipment), $key) => 'key_mismatch',
            default => null,

        };

        if ($reason !== null) {

            Log::warning('Callback HL Live rechazado.', ['reason' => $reason]);

            abort(403);

        }

        $request->merge(['booking_db' => $booking, 'event' => $event]);

        return $events($request);

    }
}
