<?php

namespace App\Console\Commands;

use App\Models\TrackingRawPayload;
use App\Models\TrackingShipment;
use App\Tracking\ContainerBlLinks;
use App\Tracking\DcsaEventFields;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecoverContainerBls extends Command
{
    protected $signature = 'tracking:recover-bls {--shipment= : ID interno del booking} {--apply : Guardar relaciones}';
    protected $description = 'Recupera relaciones explícitas de BL con contenedores existentes';

    public function handle(): int
    {

        $id = $this->option('shipment');

        if ($id !== null && (! ctype_digit($id) || (int) $id < 1)) {

            return self::INVALID;

        }

        $apply = $this->option('apply');

        $read = $matched = $missing = 0;

        $query = TrackingRawPayload::where('processing_status', 'PROCESSED')->whereNotNull('tracking_shipment_id');

        if ($id !== null) {

            $query->where('tracking_shipment_id', $id);

        }

        $query->chunkById(50, function ($batch) use ($apply, &$read, &$matched, &$missing) {

            foreach ($batch->groupBy('tracking_shipment_id') as $shipmentId => $rows) {

                DB::transaction(function () use ($apply, $shipmentId, $rows, &$read, &$matched, &$missing) {

                    $shipment = TrackingShipment::query()->when($apply, fn ($q) => $q->lockForUpdate())->findOrFail($shipmentId);

                    $containers = $shipment->containers()->get()->keyBy('equipment_reference');

                    foreach ($rows as $raw) {

                        $read++;

                        foreach ($raw->payload ?? [] as $event) {

                            if (! is_array($event) || ! ($equipment = DcsaEventFields::equipmentReference($event))) {

                                continue;

                            }

                            if (! ContainerBlLinks::documents($event)) {

                                continue;

                            }

                            if (! ($container = $containers->get($equipment))) {

                                $missing++;

                                continue;

                            }

                            $matched++;

                            if ($apply) {

                                ContainerBlLinks::record($container, $event, $raw->getRawOriginal('received_at'), $raw->getRawOriginal('created_at'));

                            }

                        }

                    }

                });

            }

        });

        $this->info(($apply ? 'Aplicado' : 'Simulación')." | Payloads $read | Eventos con BL y contenedor $matched | Sin contenedor registrado $missing");

        return self::SUCCESS;

    }
}
