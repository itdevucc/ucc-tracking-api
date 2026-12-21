<?php

namespace App\Console\Commands\Shared\Bookings;

use App\Data\CarrierTrackingResponse;
use App\Models\TrackingShipment;
use App\Models\TrackingSyncRun;
use App\Tracking\CarrierConnectorManager;
use App\Tracking\CarrierTrackingAvailability;
use App\Tracking\DcsaEventIngestionService;
use App\Tracking\HapagPollingPaused;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Throwable;

class RecoverFailedBookings extends Command
{
    protected $signature = 'tracking:recover-failed
        {--booking= : Referencia exacta del booking}
        {--apply : Consultar a la naviera y recuperar solo si devuelve eventos}';

    protected $description = 'Recupera bookings detenidos por HTTP 404 o 429 al alcanzar el límite de fallos';

    public function handle(
        CarrierConnectorManager $connectors,
        DcsaEventIngestionService $ingestion,
        CarrierTrackingAvailability $availability,
    ): int
    {

        $query = $this->eligible()->with('carrier')->orderBy('id');

        if ($this->input->hasParameterOption('--booking')) {

            $booking = trim((string) $this->option('booking'));

            if ($booking === '') {

                $this->error('Indica el booking o quita --booking para consultar todos.');

                return self::INVALID;

            }

            $query->where('booking_reference', $booking);

        }

        $shipments = $query->get();

        $this->info('Elegibles: '.$shipments->count());

        if (! $this->option('apply')) {

            foreach ($shipments as $shipment) {

                $this->line($shipment->booking_reference.' | '.$shipment->carrier->code.' | '.str($shipment->last_error)->before(':'));

            }

            $this->info('Solo consulta local. Usa --apply para consultar a las navieras.');

            return self::SUCCESS;

        }

        $results = [];

        foreach ($shipments as $shipment) {

            try {

                $result = $this->recover($shipment, $connectors, $ingestion, $availability);

            } catch (Throwable $error) {

                $result = 'ERROR';

                $this->error($error::class);

            }

            $results[$result] = ($results[$result] ?? 0) + 1;

            $this->line($shipment->booking_reference.' | '.$result);

        }

        foreach ($results as $result => $count) {

            $this->info("$result: $count");

        }

        return isset($results['ERROR']) ? self::FAILURE : self::SUCCESS;

    }

    private function eligible(): Builder
    {

        // Los fallos anteriores no guardaban el estado HTTP en tracking_sync_runs.
        return TrackingShipment::query()
            ->where('sync_enabled', false)
            ->whereNull('tracking_completed_at')
            ->where('consecutive_failures', '>=', config('tracking.sync.max_failures'))
            ->where(function (Builder $query) {

                $query->where('last_error', 'like', 'HTTP request returned status code 404:%')
                    ->orWhere('last_error', 'like', 'HTTP request returned status code 429:%');

            });

    }

    private function recover(
        TrackingShipment $shipment,
        CarrierConnectorManager $connectors,
        DcsaEventIngestionService $ingestion,
        CarrierTrackingAvailability $availability,
    ): string
    {

        $run = TrackingSyncRun::create([
            'tracking_shipment_id' => $shipment->id,
            'carrier_id' => $shipment->carrier_id,
            'trigger' => 'RECOVERY',
            'request_parameters' => ['booking_reference' => $shipment->booking_reference],
            'started_at' => now(),
        ]);

        try {

            $response = $connectors->for($shipment->carrier->connector)->fetch($shipment);

            $run->http_status = $response->httpStatus;

            $run->payload_count = count($response->events);

            if (! $response->events) {

                $run->status = 'DEFERRED';

                $run->error_message = 'La naviera no devolvió eventos.';

                return 'SIN EVENTOS';

            }

            $result = $this->restore($shipment, $response, $ingestion);

            if ($result === null) {

                $run->status = 'DEFERRED';

                $run->error_message = 'El booking dejó de ser elegible.';

                return 'OMITIDO';

            }

            $run->events_created = $result['created'];

            $run->events_updated = $result['updated'];

            $run->status = 'COMPLETED';

            $availability->markAvailable($shipment);

            return 'RECUPERADO';

        } catch (HapagPollingPaused $pause) {

            $run->status = 'DEFERRED';

            $run->http_status = $pause->received429 ? 429 : null;

            $run->error_message = $pause->getMessage();

            return 'HAPAG EN PAUSA';

        } catch (Throwable $error) {

            $run->status = 'FAILED';

            $run->error_message = $error::class;

            if ($error instanceof RequestException) {

                $run->http_status = $error->response->status();

                if (in_array($run->http_status, [404, 429], true)) {

                    return 'HTTP '.$run->http_status;

                }

            }

            throw $error;

        } finally {

            $run->finished_at = now();

            $run->save();

        }

    }

    private function restore(TrackingShipment $shipment, CarrierTrackingResponse $response, DcsaEventIngestionService $ingestion): ?array
    {

        // La ingesta concurrente puede causar un deadlock. Reutilizar la respuesta sin repetir la consulta HTTP.
        return DB::transaction(function () use ($shipment, $response, $ingestion) {

            // El estado pudo cambiar durante la consulta. Serializar con la ingesta de MSC.
            $current = $this->eligible()->whereKey($shipment->id)->lockForUpdate()->first();

            if (! $current || $current->stopSyncIfDestinationReached()) {

                return null;

            }

            $current->update(['sync_enabled' => true]);

            return $ingestion->ingest($current, $response);

        }, attempts: 3);

    }
}
