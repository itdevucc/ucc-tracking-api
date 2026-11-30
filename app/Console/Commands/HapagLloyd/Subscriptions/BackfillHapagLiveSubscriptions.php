<?php

namespace App\Console\Commands\HapagLloyd\Subscriptions;

use App\Jobs\SubscribeHapagLiveContainer;
use App\Models\TrackingContainer;
use App\Models\TrackingShipment;
use Illuminate\Console\Command;

class BackfillHapagLiveSubscriptions extends Command
{
    protected $signature = 'tracking:hapag-live-backfill
        {--booking= : Limitar a un booking}
        {--apply : Ejecutar las altas y guardar los IDs confirmados}';

    protected $description = 'Registra en HL Live los refrigerados pendientes de bookings activos de Hapag-Lloyd';

    public function handle(): int
    {

        $apply = $this->option('apply');

        $booking = $this->option('booking');

        if ($this->input->hasParameterOption('--booking') && blank($booking)) {

            $this->error('Indique una referencia válida en --booking.');

            return self::FAILURE;

        }

        if ($apply && ! $this->hasSubscriptionSettings()) {

            $this->error('Configure las credenciales, el paquete, el secreto y la URL HTTPS del receptor de HL Live.');

            return self::FAILURE;

        }

        $shipments = TrackingShipment::query()
            ->where('sync_enabled', true)
            ->whereNull('tracking_completed_at')
            ->whereHas('carrier', fn ($query) => $query->where('connector', 'hapag-lloyd'))
            ->when($booking !== null, fn ($query) => $query->where('booking_reference', $booking))
            ->with('containers')
            ->lazyById(100);

        $pending = 0;

        $confirmed = 0;

        $withoutEquipmentCode = 0;

        foreach ($shipments as $shipment) {

            foreach ($shipment->containers as $container) {

                if (blank($container->iso_equipment_code) && blank($container->hapag_live_subscription_id)) {

                    $withoutEquipmentCode++;

                }

                if (! $container->isReefer() || filled($container->hapag_live_subscription_id)) {

                    continue;

                }

                $pending++;

                $reference = $shipment->booking_reference.' / '.$container->equipment_reference;

                if (! $apply) {

                    $this->line($reference);

                    continue;

                }

                if ($this->subscribe($container)) {

                    $confirmed++;

                    $this->info($reference.' confirmado');

                } else {

                    $this->warn($reference.' pendiente. Revise el log y el callback de la suscripción en HL Live.');

                }

            }

        }

        $this->line("Refrigerados candidatos: {$pending}. Sin código ISO: {$withoutEquipmentCode}.");

        if (! $apply) {

            $this->info('Vista previa. Use --apply para ejecutar.');

            return self::SUCCESS;

        }

        $this->info("Confirmados: {$confirmed} de {$pending}.");

        return $confirmed === $pending ? self::SUCCESS : self::FAILURE;

    }

    private function subscribe(TrackingContainer $container): bool
    {

        SubscribeHapagLiveContainer::dispatchSync($container->id, manual: true);

        return filled($container->fresh()?->hapag_live_subscription_id);

    }

    private function hasSubscriptionSettings(): bool
    {

        $settings = config('tracking.hapag_live');

        $callback = $settings['callback_url'] ?? '';

        return filled($settings['client_id'] ?? null)
            && filled($settings['client_secret'] ?? null)
            && filled($settings['package_name'] ?? null)
            && filled($settings['callback_secret'] ?? null)
            && filter_var($callback, FILTER_VALIDATE_URL)
            && parse_url($callback, PHP_URL_SCHEME) === 'https'
            && rtrim((string) parse_url($callback, PHP_URL_PATH), '/') !== '/api/v1/hapag-live/events';

    }
}
