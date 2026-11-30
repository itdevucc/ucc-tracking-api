<?php

namespace App\Tracking;

class HapagLiveCallback
{
    public static function url(string $booking, string $equipment): string
    {

        $url = (string) config('tracking.hapag_live.callback_url');

        if (rtrim((string) parse_url($url, PHP_URL_PATH), '/') !== '/api/v1/hapag-live/callback') {

            return $url;

        }

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query([
            'booking' => $booking,
            'key' => self::key($booking, $equipment),
        ], '', '&', PHP_QUERY_RFC3986);

    }

    public static function key(string $booking, string $equipment): string
    {

        return hash_hmac('sha256', $booking.'|'.strtoupper(trim($equipment)), (string) config('tracking.hapag_live.callback_secret'));

    }
}
