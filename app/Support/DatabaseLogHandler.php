<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Monolog\Handler\AbstractHandler;
use Monolog\LogRecord;
use Throwable;

final class DatabaseLogHandler extends AbstractHandler
{
    public const MODULES = ['HL Live', 'Hapag', 'MSC', 'Sistema'];

    private bool $writing = false;

    public function handle(LogRecord $record): bool
    {

        if ($this->writing || ! $this->isHandling($record)) {

            return false;

        }

        $this->writing = true;

        try {

            $row = $this->row($record);

            // Keep MySQL logs independent of rollbacks in the business transaction.
            $connection = DB::connection();

            if ($connection->getDriverName() === 'mysql' && $connection->transactionLevel() > 0) {

                $connection = DB::connection(DB::getDefaultConnection().'::write');

            }

            $connection->table('system_logs')->insert($row);

        } catch (Throwable $failure) {

            // Avoid routing a database failure back through Laravel's logger.
            error_log('system_logs unavailable ('.$failure::class.') '.$record->level->name.' '.($row['message'] ?? ''));

        } finally {

            $this->writing = false;

        }

        return ! $this->bubble;

    }

    private function row(LogRecord $record): array
    {

        $error = $record->context['exception'] ?? null;

        $error = $error instanceof Throwable ? $error : null;

        $status = $error instanceof RequestException
            ? $error->response->status() : ($record->context['http_status'] ?? null);

        $status = is_numeric($status) && $status >= 100 && $status <= 599 ? (int) $status : null;

        $trace = [];

        if ($error) {

            $trace[] = $error->getFile().':'.$error->getLine();

            foreach (array_slice($error->getTrace(), 0, 60) as $frame) {

                $trace[] = ($frame['class'] ?? '').'::'.($frame['function'] ?? '').' '.($frame['file'] ?? '').':'.($frame['line'] ?? '');

            }

        }

        $trace = str_replace(base_path().DIRECTORY_SEPARATOR, '', implode("\n", $trace));

        $module = $record->context['module'] ?? null;

        if (! in_array($module, self::MODULES, true)) {

            $source = $trace."\n".$record->message;

            $module = match (true) {

                (bool) preg_match('/Hapag[ _-]?Live|HL[ _-]?Live/i', $source) => 'HL Live',
                stripos($source, 'hapag') !== false => 'Hapag',
                (bool) preg_match('/(?<![a-z])msc/i', $source) => 'MSC',
                default => 'Sistema',

            };

        }

        $noise = in_array($module, ['Hapag', 'MSC'], true) && in_array($status, [404, 429], true);

        $context = [];

        foreach (['request_id', 'container_id', 'shipment_id', 'reason', 'provider_reason', 'package_name', 'error_type', 'error', 'userId'] as $key) {

            if (is_scalar($record->context[$key] ?? null)) {

                $context[$key] = $this->clean((string) $record->context[$key]);

            }

        }

        return [
            'created_at' => $record->datetime->format('Y-m-d H:i:s'),
            'module' => $module,
            'level' => $record->level->getName(),
            'http_status' => $status,
            'tracking_noise' => $noise,
            'message' => match (true) {

                $error instanceof RequestException => "$module HTTP $status",
                $error instanceof QueryException => 'Error SQL '.$error->getCode(),
                default => $this->clean($record->message),

            },
            'context' => $context ? json_encode($context, JSON_INVALID_UTF8_SUBSTITUTE) : null,
            'exception' => $error ? $error::class : null,
            'trace' => $noise || ! $trace ? null : mb_strcut($trace, 0, 24000),
        ];

    }

    private function clean(string $value): string
    {

        return preg_replace('~https?://\S+|Bearer\s+\S+|[\w-]*(?:password|secret|token|authorization|api[_-]?key)[\w-]*"?\s*[:=]\s*.*~is', '[oculto]', mb_strcut($value, 0, 8000));

    }
}
