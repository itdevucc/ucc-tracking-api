<?php

namespace App\Tracking;

use RuntimeException;

class HapagPollingPaused extends RuntimeException
{
    public function __construct(public readonly int $seconds, public readonly bool $received429 = false)
    {

        parent::__construct("Hapag Track & Trace en pausa durante {$seconds} segundos.");

    }
}
