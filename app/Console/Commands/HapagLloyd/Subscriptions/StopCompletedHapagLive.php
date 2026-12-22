<?php

namespace App\Console\Commands\HapagLloyd\Subscriptions;

use App\Models\TrackingContainer;
use App\Models\TrackingShipment;
use App\Tracking\HapagLiveClient;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Throwable;

class StopCompletedHapagLive extends Command implements Isolatable
{
    protected $signature = 'tracking:hapag-live-stop-completed {--apply : Cancelar en HL Live}';

    protected $description = 'Detiene HL Live en bookings finalizados. Sin --apply solo muestra los candidatos';

    public function handle(HapagLiveClient $client): int
    {

        $completed = TrackingShipment::query()
            ->whereNotNull('tracking_completed_at')
            ->whereHas('carrier', fn ($query) => $query->where('connector', 'hapag-lloyd'))
            ->select('id');

        $pending = TrackingContainer::query()
            ->whereIn('tracking_shipment_id', $completed)
            ->whereNull('hapag_live_stopped_at')
            ->where('hapag_live_subscription_id', '<>', '');

        $failed = $stopped = $total = 0;

        foreach ($pending->lazyById(100) as $container) {

            $total++;

            if (! $this->option('apply')) {

                $this->line($container->equipment_reference);

                continue;

            }

            $id = $container->hapag_live_subscription_id;

            try {

                // A shared ID could belong to a trip that is still active.
                if (TrackingContainer::where('hapag_live_subscription_id', $id)
                    ->whereKeyNot($container->id)->whereNull('hapag_live_stopped_at')->exists()) {

                    throw new \LogicException('Shared subscription');

                }

                $response = $client->stop($id);

                if (! in_array($response->status(), [200, 204], true)) {

                    throw new \UnexpectedValueException('Unconfirmed cancellation');

                }

                // Keep the subscription ID for historical readings.
                $container->update(['hapag_live_stopped_at' => now()]);

                $stopped++;

            } catch (Throwable $error) {

                $failed++;

                Log::warning('Baja de HL Live pendiente.', [
                    'container_id' => $container->id,
                    'http_status' => $error instanceof RequestException ? $error->response->status() : null,
                    'error_type' => $error::class,
                ]);

            }

        }

        $this->info("Candidatos: {$total}. Bajas confirmadas: {$stopped}. Fallidas: {$failed}.");

        return $failed ? self::FAILURE : self::SUCCESS;

    }
}
