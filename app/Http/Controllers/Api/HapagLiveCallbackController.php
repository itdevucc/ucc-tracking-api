<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Tracking\HapagLiveCallbackIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class HapagLiveCallbackController extends Controller
{
    public function __invoke(Request $request, HapagLiveEventController $events): JsonResponse
    {

        $token = $request->query('token');

        $reason = match (true) {

            blank(config('tracking.hapag_live.callback_secret')) => 'missing_server_secret',
            ! is_string($token) || $token === '' => 'missing_token',
            ! preg_match('/^[a-f0-9]{64}$/D', $token) => 'invalid_token',
            default => null,

        };

        if ($reason !== null) {

            $request->attributes->set('hl_rejection', $reason);

            Log::warning('Callback HL Live rechazado.', ['reason' => $reason, 'request_id' => $request->attributes->get('hl_request_id')]);

            abort(403);

        }

        $identity = HapagLiveCallbackIdentity::find($token);

        if (! $identity) {

            $request->attributes->set('hl_rejection', 'token_mismatch');

            Log::warning('Callback HL Live rechazado.', ['reason' => 'token_mismatch', 'request_id' => $request->attributes->get('hl_request_id')]);

            abort(403);

        }

        $request->attributes->set('hl_identity', $identity);

        $body = $request->json()->all();

        $event = $body['event'] ?? $body;

        $equipment = data_get($event, 'payload.equipmentReference');

        if ($equipment !== null && (! is_string($equipment) || (trim($equipment) !== ''
            && strtoupper(trim($equipment)) !== strtoupper(trim($identity['equipment_reference']))))) {

            $request->attributes->set('hl_rejection', 'equipment_conflict');

            abort(403);

        }

        if (is_array($event['payload'] ?? null)) {

            $event['payload']['equipmentReference'] = $identity['equipment_reference'];

        }

        $request->merge(['booking_db' => $identity['booking_reference'], 'event' => $event]);

        return $events($request);

    }
}
