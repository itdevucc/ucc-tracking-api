<?php

namespace App\Console\Commands\HapagLloyd\Subscriptions;

use App\Tracking\HapagLiveCallback;
use App\Tracking\HapagLiveClient;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Validation\ValidationException;
use LogicException;

class HapagLiveSubscriptions extends Command
{
    protected $signature = 'tracking:hapag-live
        {action=list : list, show, create, update, stop o secret}
        {--id= : ID de suscripción para show/update/stop/secret}
        {--booking= : Referencia del booking}
        {--container= : Referencia del contenedor}
        {--limit=100 : Máximo de suscripciones en list}
        {--sort= : Orden del listado, por ejemplo subscriptionCreatedDateTime:DESC}';

    protected $description = 'Gestiona suscripciones HL Live (no consulta telemetría)';

    public function handle(HapagLiveClient $client): int
    {

        $action = $this->argument('action');

        if (! in_array($action, ['list', 'show', 'create', 'update', 'stop', 'secret'], true)) {

            $this->error('Acción inválida: use list, show, create, update, stop o secret.');

            return self::FAILURE;

        }

        $id = (string) $this->option('id');

        if (in_array($action, ['show', 'update', 'stop', 'secret'], true) && trim($id) === '') {

            $this->error('Esta acción requiere --id.');

            return self::FAILURE;

        }

        if ($action === 'list' && ! preg_match('/^[1-9][0-9]*$/', (string) $this->option('limit'))) {

            $this->error('--limit debe ser un entero positivo.');

            return self::FAILURE;

        }

        // Keep secrets out of command arguments and console output.
        $body = array_filter([
            'callbackUrl' => config('tracking.hapag_live.callback_url'),
            'secret' => config('tracking.hapag_live.callback_secret'),
            'packageName' => config('tracking.hapag_live.package_name'),
            'carrierBookingReference' => $this->option('booking'),
            'equipmentReference' => $this->option('container'),
        ], fn ($value) => $value !== null && $value !== '');

        if (in_array($action, ['create', 'update'], true) && rtrim((string) parse_url($body['callbackUrl'] ?? '', PHP_URL_PATH), '/') === '/api/v1/hapag-live/callback') {

            if (blank($body['carrierBookingReference'] ?? null) || blank($body['equipmentReference'] ?? null)) {

                $this->error('El callback directo requiere --booking y --container para generar el token.');

                return self::FAILURE;

            }

            $body['callbackUrl'] = HapagLiveCallback::url($body['carrierBookingReference'], $body['equipmentReference']);

        }

        try {

            $response = match ($action) {

                'list' => $client->subscriptions((int) $this->option('limit'), $this->option('sort')),
                'show' => $client->subscription($id),
                'create' => $client->create($body),
                'update' => $client->update($id, $body),
                'stop' => $client->stop($id),
                'secret' => $client->updateSecret($id, (string) config('tracking.hapag_live.callback_secret')),

            };

        } catch (ValidationException $exception) {

            foreach ($exception->errors() as $field => $messages) {

                $this->error($field.': '.implode(' ', $messages));

            }

            return self::FAILURE;

        } catch (RequestException $exception) {

            $this->error('HL Live respondió HTTP '.$exception->response->status().'. Revise permisos, paquete y referencias.');

            return self::FAILURE;

        } catch (ConnectionException) {

            $this->error('No se pudo conectar con HL Live. La operación puede haber llegado al servidor; consulte list antes de repetirla.');

            return self::FAILURE;

        } catch (LogicException $exception) {

            $this->error($exception->getMessage());

            return self::FAILURE;

        }

        if (! $response->successful()) {

            $this->error('Respuesta inesperada de HL Live: HTTP '.$response->status());

            return self::FAILURE;

        }

        if ($action === 'create' && $response->status() === 200) {

            $this->warn('Ya existe una suscripción activa. Use list para consultar su ID.');

        } else {

            $this->info('HL Live: HTTP '.$response->status());

        }

        $showCallback = in_array($action, ['list', 'show'], true);

        $data = $response->json();

        $items = $action === 'list' ? $data : [$data];

        $headers = ['ID', 'Estado', 'Paquete'];

        if ($showCallback) {

            $headers[] = 'Callback URL';

        }

        $rows = [];

        foreach (is_array($items) ? $items : [] as $item) {

            if (is_array($item) && isset($item['subscriptionId'])) {

                $row = [$item['subscriptionId'], $item['subscriptionStatus'] ?? '', $item['packageName'] ?? ''];

                if ($showCallback) {

                    $callback = data_get($item, 'subscriptionBody.callbackUrl');

                    $row[] = is_string($callback) && filled($callback)
                        ? \Symfony\Component\Console\Formatter\OutputFormatter::escape($callback)
                        : 'No disponible';

                }

                $rows[] = $row;

            }

        }

        if ($rows !== []) {

            $this->table($headers, $rows);

        }

        return self::SUCCESS;

    }
}
