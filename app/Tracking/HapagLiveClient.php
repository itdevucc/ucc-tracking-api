<?php

namespace App\Tracking;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use LogicException;

/** HL LIVE Subscription 3.0.7; telemetry is delivered separately by callback. */
class HapagLiveClient
{
    public function subscriptions(int $limit = 100, ?string $sort = null): Response
    {

        $query = Validator::make(['limit' => $limit, 'sort' => $sort], [
            'limit' => ['required', 'integer', 'min:1'],
            'sort' => ['nullable', 'string'],
        ])->validate();

        return $this->request()->get('/event-subscriptions', array_filter($query, fn ($value) => $value !== null))->throw();

    }

    public function subscription(string $id): Response
    {

        return $this->request()->get($this->path($id))->throw();

    }

    // A 200 means an existing subscription (Error schema); only 201 means created.
    public function create(array $attributes): Response
    {

        $body = $this->body($attributes);

        return $this->request()->post('/event-subscriptions', $body)->throw();

    }

    public function update(string $id, array $attributes): Response
    {

        $body = $this->body($attributes);

        return $this->request()->put($this->path($id), $body)->throw();

    }

    public function stop(string $id): Response
    {

        return $this->request()->delete($this->path($id))->throw();

    }

    public function updateSecret(string $id, string $secret): Response
    {

        $body = Validator::make(['secret' => $secret], [
            'secret' => ['required', 'string', 'max:255'],
        ])->validate();

        return $this->request()->put($this->path($id).'/secret', $body)->throw();

    }

    private function body(array $attributes): array
    {

        return Validator::make($attributes, [
            'callbackUrl' => ['required', 'url:http,https'],
            'secret' => ['required', 'string', 'max:255'],
            'carrierBookingReference' => ['sometimes', 'required', 'string', 'max:35', 'regex:/^\S+(\s+\S+)*$/u'],
            'equipmentReference' => ['sometimes', 'required', 'string', 'max:11', 'regex:/^\S+(\s+\S+)*$/u'],
            'packageName' => ['sometimes', 'required', 'string', 'max:30'],
        ])->validate();

    }

    private function path(string $id): string
    {

        Validator::make(['id' => $id], ['id' => ['required', 'string']])->validate();

        return '/event-subscriptions/'.rawurlencode($id);

    }

    private function request(): PendingRequest
    {

        $id = config('tracking.hapag_live.client_id');

        $secret = config('tracking.hapag_live.client_secret');

        $url = config('tracking.hapag_live.base_url');

        if (! $id || ! $secret) {

            throw new LogicException('Faltan HAPAG_LIVE_CLIENT_ID o HAPAG_LIVE_CLIENT_SECRET.');

        }

        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {

            throw new LogicException('HAPAG_LIVE_BASE_URL debe ser una URL HTTPS válida.');

        }

        return Http::baseUrl(rtrim($url, '/'))->acceptJson()->asJson()
            ->withHeaders(['X-IBM-Client-Id' => $id, 'X-IBM-Client-Secret' => $secret])
            ->connectTimeout(10)->timeout(30)->withoutRedirecting();

    }
}
