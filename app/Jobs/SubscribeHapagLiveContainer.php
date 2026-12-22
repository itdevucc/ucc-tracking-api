<?php

namespace App\Jobs;

use App\Models\TrackingContainer;
use App\Models\TrackingShipment;
use App\Tracking\HapagLiveCallback;
use App\Tracking\HapagLiveClient;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Throwable;

class SubscribeHapagLiveContainer implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $containerId, public bool $manual = false)
    {

        $this->onQueue('tracking');

    }

    public function uniqueId(): string
    {

        return (string) $this->containerId;

    }

    public function handle(HapagLiveClient $client): void
    {

        $container = TrackingContainer::find($this->containerId);

        if ((! $this->manual && ! config('tracking.hapag_live.auto_subscribe')) || ! $container?->isReefer() || $container->hapag_live_subscription_id) {

            return;

        }

        $shipment = TrackingShipment::with('carrier')->find($container->tracking_shipment_id);

        if (! $shipment?->sync_enabled || $shipment->tracking_completed_at || $shipment->carrier?->connector !== 'hapag-lloyd') {

            return;

        }

        $attributes = [
            'carrierBookingReference' => $shipment->booking_reference,
            'equipmentReference' => $container->equipment_reference,
            'packageName' => config('tracking.hapag_live.package_name'),
            'callbackUrl' => HapagLiveCallback::url($shipment->booking_reference, $container->equipment_reference),
            'secret' => config('tracking.hapag_live.callback_secret'),
        ];

        try {

            $response = $client->create($attributes);

            $id = match ($response->status()) {

                201 => $response->json('subscriptionId'),
                200 => $this->existingId($client, $attributes),
                default => null,

            };

        } catch (Throwable $exception) {

            Log::warning('Falló el alta de HL Live.', [
                'container_id' => $this->containerId,
                'http_status' => $exception instanceof RequestException ? $exception->response->status() : null,
                'package_name' => $attributes['packageName'],
                'provider_reason' => $exception instanceof RequestException ? $this->providerReason($exception) : null,
                'error_type' => $exception::class,
            ]);

            return;

        }

        if (is_string($id) && $id !== '') {

            $container->update(['hapag_live_subscription_id' => $id]);

        } else {

            Log::warning('No se confirmó el alta de HL Live.', ['container_id' => $this->containerId]);

        }

    }

    private function providerReason(RequestException $exception): ?string
    {

        if ($exception->response->status() !== 403) {

            return null;

        }

        $body = strtolower($exception->response->body());

        return match (true) {

            str_contains($body, 'not yet valid') => 'package_not_yet_valid',
            str_contains($body, 'expired') => 'expired',
            str_contains($body, 'not allowed'), str_contains($body, 'not authorized') => 'not_authorized',
            default => 'forbidden_unspecified',

        };

    }

    private function existingId(HapagLiveClient $client, array $attributes): mixed
    {

        foreach ($client->subscriptions()->json() ?? [] as $subscription) {

            $filters = data_get($subscription, 'subscriptionBody.reeferSubscriptionBody');

            if (data_get($subscription, 'subscriptionStatus') === 'ACTIVE'
                && data_get($subscription, 'packageName') === $attributes['packageName']
                && data_get($subscription, 'subscriptionBody.callbackUrl') === $attributes['callbackUrl']
                && data_get($filters, 'carrierBookingReference') === $attributes['carrierBookingReference']
                && data_get($filters, 'equipmentReference') === $attributes['equipmentReference']) {

                return data_get($subscription, 'subscriptionId');

            }

        }

        return null;

    }
}
