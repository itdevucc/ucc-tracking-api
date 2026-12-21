<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TrackingShipment;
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

        $token = $request->query('token');

        $equipment = data_get($event, 'payload.equipmentReference');

        $reason = match (true) {

            blank(config('tracking.hapag_live.callback_secret')) => 'missing_server_secret',
            ! is_string($token) || $token === '' => 'missing_token',
            ! preg_match('/^[a-f0-9]{64}$/', $token) => 'invalid_token',
            ! is_string($equipment) || $equipment === '' => 'missing_equipment',
            default => null,

        };

        if ($reason !== null) {

            $request->attributes->set('hl_rejection', $reason);

            Log::warning('Callback HL Live rechazado.', ['reason' => $reason, 'request_id' => $request->attributes->get('hl_request_id')]);

            abort(403);

        }

        $equipment = strtoupper(trim($equipment));

        $booking = TrackingShipment::query()
            ->whereHas('carrier', fn ($query) => $query->where('connector', 'hapag-lloyd'))
            ->whereHas('containers', fn ($query) => $query
                ->where('equipment_reference', $equipment)
                ->whereNotNull('hapag_live_subscription_id'))
            ->pluck('booking_reference')
            ->first(fn ($booking) => hash_equals(HapagLiveCallback::token($booking, $equipment), $token));

        if ($booking === null) {

            $request->attributes->set('hl_rejection', 'token_mismatch');

            Log::warning('Callback HL Live rechazado.', ['reason' => 'token_mismatch', 'request_id' => $request->attributes->get('hl_request_id')]);

            abort(403);

        }

        $request->merge(['booking_db' => $booking, 'event' => $event]);

        return $events($request);

    }
}
