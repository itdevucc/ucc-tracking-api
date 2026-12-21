<?php

namespace App\Console\Commands\HapagLloyd;

use App\Http\Controllers\Api\HapagLiveCallbackController;
use App\Http\Controllers\Api\HapagLiveEventController;
use App\Tracking\HapagLiveCallback;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ReprocessHapagLiveCallbacks extends Command
{
    protected $signature = 'hapag-live:reprocess
        {--id= : UUID del callback}
        {--container= : Referencia del contenedor}
        {--apply : Guardar los eventos y registrar el resultado}';

    protected $description = 'Lista o reprocesa rechazos de validación autenticados de HL Live';

    public function handle(HapagLiveCallbackController $callback, HapagLiveEventController $events): int
    {

        $query = DB::table('hapag_live_callback_requests')
            ->where('status', 'rejected')
            ->where('reason', 'validation_failed')
            ->where('token_status', 'matched')
            ->whereNull('reprocessed_at');

        if ($this->input->hasParameterOption('--id')) {

            if (! Str::isUuid((string) $this->option('id'))) {

                $this->error('Indica un UUID válido.');

                return self::FAILURE;

            }

            $query->where('id', $this->option('id'));

        }

        if ($this->input->hasParameterOption('--container')) {

            $reference = strtoupper(trim((string) $this->option('container')));

            if ($reference === '') {

                $this->error('Indica el contenedor.');

                return self::FAILURE;

            }

            $query->where('equipment_reference', $reference);

        }

        $pending = $query->orderBy('received_at')->orderBy('id')->get(['id', 'equipment_reference', 'received_at']);

        $this->info('Callbacks pendientes de reprocesar: '.$pending->count());

        $failed = 0;

        foreach ($pending as $row) {

            $this->line("{$row->id} {$row->equipment_reference} {$row->received_at}");

            if (! $this->option('apply')) {

                continue;

            }

            try {

                $result = DB::transaction(function () use ($query, $row, $callback, $events) {

                    $record = (clone $query)->where('id', $row->id)->first();

                    if (! $record) {

                        return 'omitido';

                    }

                    $result = $this->reprocess($record, $callback, $events);

                    DB::table('hapag_live_callback_requests')->where('id', $record->id)->update([
                        'reprocessed_at' => now('UTC'),
                        'reprocess_result' => $result,
                    ]);

                    return $result;

                });

                $this->info($result);

            } catch (Throwable $error) {

                $failed++;

                $this->error($error->getMessage() ?: $error::class);

            }

        }

        if (! $this->option('apply')) {

            $this->info('Solo consulta. Usa --apply para reprocesar.');

        }

        return $failed ? self::FAILURE : self::SUCCESS;

    }

    private function reprocess(object $record, HapagLiveCallbackController $callback, HapagLiveEventController $events): string
    {

        if ($record->payload_encoding !== 'utf8' || blank($record->booking_reference) || blank($record->equipment_reference)) {

            throw new RuntimeException('Falta la identidad original o el cuerpo no está en UTF-8.');

        }

        $token = HapagLiveCallback::token($record->booking_reference, $record->equipment_reference);

        $request = Request::create('/api/v1/hapag-live/callback?token='.$token, 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $record->payload);

        $response = $callback($request, $events);

        $identity = $request->attributes->get('hl_identity');

        if (! $response->isSuccessful() || $identity['tracking_container_id'] != $record->tracking_container_id
            || $identity['tracking_shipment_id'] != $record->tracking_shipment_id) {

            throw new RuntimeException('No se pudo procesar con la suscripción original.');

        }

        return $response->getData(true)['status'];

    }
}
