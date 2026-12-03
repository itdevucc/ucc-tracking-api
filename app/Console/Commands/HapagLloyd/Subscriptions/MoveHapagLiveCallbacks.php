<?php

namespace App\Console\Commands\HapagLloyd\Subscriptions;

use App\Models\TrackingShipment;
use App\Tracking\HapagLiveCallback;
use App\Tracking\HapagLiveClient;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Throwable;

class MoveHapagLiveCallbacks extends Command
{
    protected $signature = 'tracking:hapag-live-move-callbacks
        {--booking= : Limitar a un booking}
        {--limit=1000 : Máximo de suscripciones a consultar en HL Live}
        {--all-local : Incluir bookings locales finalizados o con sincronización desactivada}
        {--apply : Actualizar callbacks y guardar los IDs confirmados}';

    protected $description = 'Mueve a TAPI las suscripciones existentes de bookings activos de Hapag-Lloyd';

    public function handle(HapagLiveClient $client): int
    {

        $booking = $this->option('booking');

        $apply = $this->option('apply');

        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);

        $callback = (string) config('tracking.hapag_live.callback_url');

        $secret = config('tracking.hapag_live.callback_secret');

        if (! $limit || ($this->input->hasParameterOption('--booking') && blank($booking))) {

            $this->error('Revise --booking y --limit.');

            return self::INVALID;

        }

        if (! filter_var($callback, FILTER_VALIDATE_URL) || parse_url($callback, PHP_URL_SCHEME) !== 'https'
            || parse_url($callback, PHP_URL_PATH) !== '/api/v1/hapag-live/callback'
            || parse_url($callback, PHP_URL_QUERY) !== null || parse_url($callback, PHP_URL_FRAGMENT) !== null
            || blank($secret)) {

            $this->error('Configure la URL HTTPS del callback directo de TAPI y su secreto.');

            return self::FAILURE;

        }

        try {

            $subscriptions = $client->subscriptions($limit)->json();

        } catch (Throwable $exception) {

            $this->error('Error al consultar HL Live: '.$this->errorLabel($exception));

            return self::FAILURE;

        }

        if (! is_array($subscriptions) || ! array_is_list($subscriptions)) {

            $this->error('HL Live no devolvió una lista de suscripciones.');

            return self::FAILURE;

        }

        if (count($subscriptions) >= $limit) {

            $this->error('El listado alcanzó --limit. Aumente el límite para evitar coincidencias incompletas.');

            return self::FAILURE;

        }

        $active = collect($subscriptions)
            ->filter(fn ($item) => data_get($item, 'subscriptionStatus') === 'ACTIVE')
            ->groupBy(fn ($item) => $this->reference(
                (string) data_get($item, 'subscriptionBody.reeferSubscriptionBody.carrierBookingReference'),
                (string) data_get($item, 'subscriptionBody.reeferSubscriptionBody.equipmentReference'),
            ));

        $shipments = TrackingShipment::query()
            ->when(! $this->option('all-local'), fn ($query) => $query
                ->where('sync_enabled', true)
                ->whereNull('tracking_completed_at'))
            ->whereHas('carrier', fn ($query) => $query->where('connector', 'hapag-lloyd'))
            ->when($booking !== null, fn ($query) => $query->where('booking_reference', $booking))
            ->with('containers')
            ->lazyById(100);

        $matched = $missing = $ambiguous = $failed = $confirmed = 0;

        foreach ($shipments as $shipment) {

            foreach ($shipment->containers as $container) {

                $reference = $this->reference($shipment->booking_reference, $container->equipment_reference);

                $matches = $active->get($reference, collect());

                if ($matches->isEmpty()) {

                    $missing += (int) ($container->isReefer() || filled($container->hapag_live_subscription_id));

                    continue;

                }

                if (filled($container->hapag_live_subscription_id)) {

                    $matches = $matches->whereStrict('subscriptionId', $container->hapag_live_subscription_id);

                }

                if ($matches->count() !== 1) {

                    $ambiguous++;

                    $this->warn($reference.' omitido: coincidencia ambigua o ID local diferente.');

                    continue;

                }

                $subscription = $matches->first();

                $id = data_get($subscription, 'subscriptionId');

                $package = data_get($subscription, 'packageName');

                if (blank($id) || blank($package)) {

                    $failed++;

                    $this->warn($reference.' omitido: faltan ID o paquete en HL Live.');

                    continue;

                }

                $matched++;

                $url = HapagLiveCallback::url($shipment->booking_reference, $container->equipment_reference);

                $needsUpdate = data_get($subscription, 'subscriptionBody.callbackUrl') !== $url;

                if (! $apply) {

                    $this->line($reference.($needsUpdate ? ' actualizar callback' : ' callback correcto'));

                    continue;

                }

                try {

                    if ($needsUpdate) {

                        $response = $client->update($id, [
                            'carrierBookingReference' => $shipment->booking_reference,
                            'equipmentReference' => $container->equipment_reference,
                            'packageName' => $package,
                            'callbackUrl' => $url,
                            'secret' => $secret,
                        ]);

                        if ($response->status() !== 200 || $response->json('subscriptionBody.callbackUrl') !== $url) {

                            $failed++;

                            $this->warn($reference.' sin confirmación del callback.');

                            continue;

                        }

                    }

                    $container->update(['hapag_live_subscription_id' => $id]);

                    $confirmed++;

                } catch (Throwable $exception) {

                    $failed++;

                    $this->warn($reference.' pendiente: '.$this->errorLabel($exception));

                }

            }

        }

        $this->line("Coincidencias: {$matched}. Sin coincidencia: {$missing}. Ambiguas: {$ambiguous}. Confirmadas: {$confirmed}. Fallos: {$failed}.");

        if (! $apply) {

            $this->info('Vista previa. Use --apply para actualizar.');

        }

        return $failed || $ambiguous ? self::FAILURE : self::SUCCESS;

    }

    private function reference(string $booking, string $equipment): string
    {

        return $booking.' / '.strtoupper(trim($equipment));

    }

    private function errorLabel(Throwable $exception): string
    {

        return $exception instanceof RequestException
            ? 'HTTP '.$exception->response->status()
            : class_basename($exception);

    }
}
