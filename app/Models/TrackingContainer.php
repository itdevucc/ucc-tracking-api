<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrackingContainer extends Model
{
    protected $guarded = [];

    public function isReefer(): bool
    {

        return preg_match('/^[A-Z0-9]{2}R[A-Z0-9]$/i', trim((string) $this->iso_equipment_code)) === 1;

    }

    public function temperatureReadings(): HasMany
    {

        return $this->hasMany(HapagLiveTemperatureReading::class);

    }

    public function events(): HasMany
    {

        return $this->hasMany(TrackingEvent::class);

    }
}
