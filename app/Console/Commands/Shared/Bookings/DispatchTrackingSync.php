<?php

namespace App\Console\Commands\Shared\Bookings;

use App\Jobs\SyncTrackingShipment;
use App\Models\TrackingShipment;
use App\Tracking\HapagRequestLimiter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tracking:dispatch {--limit= : Cantidad máxima}')]
#[Description('Envía a la cola los bookings pendientes de consultar')]
class DispatchTrackingSync extends Command
{
    public function handle(HapagRequestLimiter $limiter): int
    {

        $limit = (int) ($this->option('limit') ?: config('tracking.sync.batch_size'));

        $due = TrackingShipment::query()
            ->where('sync_enabled', true)
            ->whereNull('tracking_completed_at')
            ->where(fn ($query) => $query->whereNull('next_sync_at')->orWhere('next_sync_at', '<=', now()))
            ->orderBy('next_sync_at')
            ->orderBy('id');

        // El scheduler corre cada 10 minutos. Reservar un turno cada 15 segundos.
        $hapag = collect();

        if ($limiter->remainingSeconds() <= HapagRequestLimiter::SPACING) {

            $hapag = (clone $due)
                ->whereRelation('carrier', 'connector', 'hapag-lloyd')
                ->limit(min($limit, intdiv(600, HapagRequestLimiter::SPACING)))
                ->get();

        }

        $others = $due->whereRelation('carrier', 'connector', '!=', 'hapag-lloyd')
            ->limit($limit)->get();

        $shipments = $others->concat($hapag)->sortBy('next_sync_at')->take($limit)
            ->reject(fn ($shipment) => $shipment->stopSyncIfDestinationReached());

        $delay = 0;

        foreach ($shipments as $shipment) {

            if ($hapag->contains($shipment)) {

                SyncTrackingShipment::dispatch($shipment)->delay($delay);

                $delay += HapagRequestLimiter::SPACING;

            } else {

                SyncTrackingShipment::dispatch($shipment);

            }

        }

        $this->info("Sincronizaciones enviadas: {$shipments->count()}");

        return self::SUCCESS;

    }
}
