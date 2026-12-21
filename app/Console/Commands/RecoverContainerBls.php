<?php

namespace App\Console\Commands;

use App\Tracking\ContainerBlLinks;
use App\Tracking\DcsaEventFields;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecoverContainerBls extends Command
{
    protected $signature = 'tracking:recover-bls {--shipment= : ID interno del booking} {--apply : Guardar relaciones}
        {--pending : Revisar hasta 1000 respuestas pendientes, empezando por las más recientes}
        {--initial : Revisar todo el historial pendiente, incluidos los shipments finalizados}
        {--after=0 : Último ID de payload de un lote completado}';

    protected $description = 'Recupera relaciones explícitas de BL con contenedores existentes';

    public function handle(): int
    {

        $id = $this->option('shipment');

        $after = $this->option('after');

        if (($id !== null && (! ctype_digit($id) || (int) $id < 1)) || ! ctype_digit($after)) {

            return self::INVALID;

        }

        $apply = $this->option('apply');

        $initial = $this->option('initial');

        if ($initial && $this->option('pending')) {

            $this->error('Usa --initial para la revisión completa o --pending para la periódica.');

            return self::INVALID;

        }

        $query = DB::table('tracking_raw_payloads')
            ->where('processing_status', 'PROCESSED')
            ->whereIn('tracking_shipment_id', $this->eligibleShipments()->select('id'))
            ->where('id', '>', (int) $after);

        if ($id !== null) {

            $query->where('tracking_shipment_id', $id);

        }

        if ($initial || $this->option('pending')) {

            $query->whereNull('bl_checked_at');

        }

        if ($this->option('pending')) {

            $pending = (clone $query)->orderByDesc('id')->limit(1000)->pluck('id');

            $query->whereIn('id', $pending);

        }

        $end = (clone $query)->max('id') ?? 0;

        $query->where('id', '<=', $end);

        $total = (clone $query)->count();

        $this->info(($apply ? 'Aplicando' : 'Simulando')." | $total payloads hasta ID $end");

        $read = $matched = $missing = 0;

        $query->select('id', 'tracking_shipment_id', 'payload', 'created_at', 'received_at')
            ->chunkById($initial ? 1000 : 200, function ($batch) use ($apply, $total, &$read, &$matched, &$missing) {

                $groups = [];

                foreach ($batch as $raw) {

                    $first = min($raw->created_at ?? $raw->received_at, $raw->received_at);

                    foreach (json_decode($raw->payload, true, 512, JSON_THROW_ON_ERROR) ?? [] as $event) {

                        if (! is_array($event) || ! ($documents = ContainerBlLinks::documents($event))
                            || ! ($equipment = DcsaEventFields::equipmentReference($event))) {

                            continue;

                        }

                        $group = &$groups[$raw->tracking_shipment_id][$equipment];

                        $group['count'] = ($group['count'] ?? 0) + 1;

                        foreach ($documents as $number) {

                            $previous = $group['documents'][$number] ?? null;

                            $group['documents'][$number] = [
                                'first_seen_at' => min($previous['first_seen_at'] ?? $first, $first),
                                'last_seen_at' => max($previous['last_seen_at'] ?? $raw->received_at, $raw->received_at),
                            ];

                        }

                        unset($group);

                    }

                }

                if ($apply) {

                    [$found, $absent] = DB::transaction(function () use ($groups, $batch) {

                        $result = $this->process($groups, true);

                        DB::table('tracking_raw_payloads')->whereIn('id', $batch->pluck('id'))->update(['bl_checked_at' => now()]);

                        return $result;

                    }, 3);

                } else {

                    [$found, $absent] = $this->process($groups, false);

                }

                $matched += $found;

                $missing += $absent;

                $read += $batch->count();

                $this->line("$read/$total | Eventos con BL y contenedor $matched | Último payload ".$batch->last()->id);

            });

        $this->info(($apply ? 'Aplicado' : 'Simulación')." | Payloads $read | Eventos con BL y contenedor $matched | Sin contenedor registrado $missing");

        return self::SUCCESS;

    }

    private function eligibleShipments(): \Illuminate\Database\Query\Builder
    {

        $shipments = DB::table('tracking_shipments');

        if (! $this->option('initial')) {

            $shipments->whereNull('tracking_completed_at');

        }

        return $shipments;

    }

    private function process(array $groups, bool $apply): array
    {

        if (! $groups) {

            return [0, 0];

        }

        $ids = array_keys($groups);

        if ($apply) {

            // Same lock order as ingestion. Decode payloads before taking locks.
            $ids = $this->eligibleShipments()->whereIn('id', $ids)
                ->orderBy('id')->lockForUpdate()->pluck('id')->all();

            $groups = array_intersect_key($groups, array_flip($ids));

        }

        $containers = DB::table('tracking_containers')->whereIn('tracking_shipment_id', $ids)
            ->get(['id', 'tracking_shipment_id', 'equipment_reference']);

        $found = $absent = 0;

        $pairs = [];

        foreach ($containers as $container) {

            $shipment = $container->tracking_shipment_id;

            $equipment = $container->equipment_reference;

            $group = $groups[$shipment][$equipment] ?? null;

            if (! $group) {

                continue;

            }

            $found += $group['count'];

            unset($groups[$shipment][$equipment]);

            $pairs[$shipment][$container->id] = $group['documents'];

        }

        foreach ($groups as $remaining) {

            $absent += array_sum(array_column($remaining, 'count'));

        }

        if ($apply && $pairs) {

            $this->saveLinks($pairs);

        }

        return [$found, $absent];

    }

    private function saveLinks(array $pairs): void
    {

        $ids = array_keys($pairs);

        $numbers = [];

        foreach ($pairs as $shipment => $containers) {

            foreach ($containers as $documents) {

                foreach ($documents as $number => $dates) {

                    $numbers[$shipment][$number] = true;

                }

            }

        }

        $lookup = [];

        $fetch = static fn () => DB::table('tracking_bls')->whereIn('tracking_shipment_id', $ids)->get(['id', 'tracking_shipment_id', 'bl_number']);

        foreach ($fetch() as $bl) {

            $lookup[$bl->tracking_shipment_id][$bl->bl_number] = $bl->id;

            unset($numbers[$bl->tracking_shipment_id][$bl->bl_number]);

        }

        $new = [];

        $now = now();

        foreach ($numbers as $shipment => $missing) {

            foreach ($missing as $number => $_) {

                $new[] = ['tracking_shipment_id' => $shipment, 'bl_number' => (string) $number, 'created_at' => $now, 'updated_at' => $now];

            }

        }

        if ($new) {

            foreach (array_chunk($new, 150) as $chunk) {

                DB::table('tracking_bls')->insert($chunk);

            }

            foreach ($fetch() as $bl) {

                $lookup[$bl->tracking_shipment_id][$bl->bl_number] = $bl->id;

            }

        }

        $existing = [];

        foreach (DB::table('tracking_container_bl')->whereIn('tracking_shipment_id', $ids)->get() as $link) {

            $existing[$link->tracking_container_id][$link->tracking_bl_id] = $link;

        }

        $changes = [];

        foreach ($pairs as $shipment => $containers) {

            foreach ($containers as $container => $documents) {

                foreach ($documents as $number => $dates) {

                    $bl = $lookup[$shipment][$number];

                    $old = $existing[$container][$bl] ?? null;

                    if ($old) {

                        $dates['first_seen_at'] = min($dates['first_seen_at'], $old->first_seen_at);

                        $dates['last_seen_at'] = max($dates['last_seen_at'], $old->last_seen_at);

                        if ($dates['first_seen_at'] === $old->first_seen_at && $dates['last_seen_at'] === $old->last_seen_at) {

                            continue;

                        }

                    }

                    $changes[] = ['tracking_shipment_id' => $shipment, 'tracking_container_id' => $container, 'tracking_bl_id' => $bl] + $dates;

                }

            }

        }

        foreach (array_chunk($changes, 150) as $chunk) {

            DB::table('tracking_container_bl')->upsert($chunk, ['tracking_container_id', 'tracking_bl_id'], ['first_seen_at', 'last_seen_at']);

        }

    }
}
