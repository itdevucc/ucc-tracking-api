<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CaptureHapagLiveCallback
{
    private const TABLE = 'hapag_live_callback_requests';

    public function handle(Request $request, Closure $next): Response
    {

        if (! $request->is('api/v1/hapag-live/callback')) {

            return $next($request);

        }

        $body = $request->getContent();

        $utf8 = mb_check_encoding($body, 'UTF-8');

        $id = (string) Str::uuid();

        $request->attributes->set('hl_request_id', $id);

        $record = [
            'id' => $id,
            'received_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            'method' => $request->getRealMethod(),
            'content_type' => $request->headers->get('Content-Type'),
            'body_bytes' => strlen($body),
            'payload_encoding' => $utf8 ? 'utf8' : 'base64',
            'payload' => $utf8 ? $body : base64_encode($body),
            'status' => 'received',
        ];

        try {

            DB::table(self::TABLE)->insert($record);

        } catch (Throwable $error) {

            Log::critical('No se pudo guardar el callback HL Live.', ['request_id' => $id, 'error' => $error::class]);

            return response()->json(['message' => 'Callback storage unavailable'], 503);

        }

        try {

            $response = $next($request);

        } catch (Throwable $error) {

            $this->finish($record, $request, null, $error);

            throw $error;

        }

        // Laravel usually converts exceptions into responses before returning here.
        $this->finish($record, $request, $response, $response->exception ?? null);

        return $response;

    }

    private function finish(array $record, Request $request, ?Response $response, ?Throwable $error): void
    {

        $code = $response?->getStatusCode() ?? 500;

        $details = [];

        $reason = $request->attributes->get('hl_rejection');

        if ($code >= 400 || $error) {

            if ($error) {

                $details['exceptions'] = $this->exceptionDetails($error);

            }

            if ($error instanceof ValidationException) {

                $reason = 'validation_failed';

                $details['errors'] = $error->errors();

                $details['failed_rules'] = $error->validator->failed();

            }

            if ($response instanceof \Illuminate\Http\JsonResponse && $code < 500) {

                $details['response'] = $response->getData(true);

            }

            $raw = $request->getContent();

            $json = json_decode($raw, true);

            if (trim($raw) === '') {

                $details['body_error'] = 'empty_body';

            } elseif (json_last_error() !== JSON_ERROR_NONE) {

                $details['body_error'] = 'invalid_json';

                $details['json_error'] = json_last_error_msg();

            }

            $reason ??= $code === 404 && $request->route() ? 'subscription_not_found' : 'http_'.$code;

        }

        $identity = $request->attributes->get('hl_identity');

        $tokenStatus = match (true) {

            $identity !== null => 'matched',
            $reason === 'token_mismatch' => 'unmatched',
            in_array($reason, ['missing_token', 'invalid_token', 'missing_server_secret'], true) => $reason,
            default => 'not_checked',

        };

        if ($reason === 'equipment_conflict' && $identity) {

            $details['equipment_conflict'] = [
                'expected' => $identity['equipment_reference'],
                'received' => data_get($json['event'] ?? $json, 'payload.equipmentReference'),
            ];

        }

        $changes = ($identity ?? []) + [
            'token_status' => $tokenStatus,
            'finished_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            'http_status' => $code,
            'status' => match (true) {

                $code >= 500 => 'failed',
                $code >= 400 => 'rejected',
                $code === 201 => 'stored',
                $code === 200 => 'duplicate',
                default => 'responded',

            },
            'reason' => $reason,
            'error_details' => $details ? json_encode($details, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE) : null,
        ];

        try {

            if (DB::table(self::TABLE)->where('id', $record['id'])->update($changes)) {

                return;

            }

        } catch (Throwable $error) {

            Log::error('Falló la actualización del callback HL Live.', ['request_id' => $record['id'], 'error' => $error::class]);

            return;

        }

        Log::error('No se encontró el registro del callback HL Live.', ['request_id' => $record['id']]);

    }

    private function exceptionDetails(Throwable $error): array
    {

        $errors = [];

        do {

            $errors[] = [
                'class' => $error::class,
                'code' => $error->getCode(),
                'message' => $error->getMessage(),
                'file' => $error->getFile(),
                'line' => $error->getLine(),
                'trace' => array_map(static fn ($frame) => array_diff_key($frame, ['args' => true, 'object' => true]), $error->getTrace()),
            ];

        } while ($error = $error->getPrevious());

        return $errors;

    }
}
