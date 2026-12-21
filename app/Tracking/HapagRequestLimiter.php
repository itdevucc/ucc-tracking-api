<?php

namespace App\Tracking;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

class HapagRequestLimiter
{
    // Cuatro llamadas por minuto, incluidas páginas y consultas directas.
    public const SPACING = 15;

    private Repository $cache;

    private string $key;

    public function __construct()
    {

        $this->cache = Cache::store(config('tracking.hapag_lloyd.rate_limit_store'));

        $this->key = 'tracking:hapag:next:'.hash('sha256', (string) config('tracking.hapag_lloyd.client_id'));

    }

    public function remainingSeconds(): int
    {

        return max(0, $this->cache->get($this->key, 0) - now()->timestamp);

    }

    public function acquire(): void
    {

        $wait = $this->remainingSeconds();

        if ($wait > self::SPACING) {

            throw new HapagPollingPaused($wait);

        }

        if ($wait > 0) {

            Sleep::for($wait)->seconds();

        }

        // add es atómico: solo un worker puede reservar el siguiente turno.
        if (! $this->cache->add($this->key, now()->timestamp + self::SPACING, self::SPACING)) {

            throw new HapagPollingPaused($this->remainingSeconds());

        }

    }

    public function pause(string $retryAfter): never
    {

        $retryAfter = trim($retryAfter);

        $seconds = ctype_digit($retryAfter) ? (int) $retryAfter : (int) strtotime($retryAfter) - now()->timestamp;

        // Sin Retry-After válido, esperar 15 minutos.
        $seconds = max(60, $seconds > 0 ? $seconds : 900, $this->remainingSeconds());

        $this->cache->put($this->key, now()->timestamp + $seconds, $seconds);

        throw new HapagPollingPaused($seconds, true);

    }
}
