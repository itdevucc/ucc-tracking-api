<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HapagLiveTemperatureReading extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {

        return [
            'measured_at' => 'immutable_datetime',
            'temperature_celsius' => 'float',
            'ambient_temperature_celsius' => 'float',
            'supply_air_celsius' => 'float',
            'setpoint_celsius' => 'float',
            'latitude' => 'float',
            'longitude' => 'float',
        ];

    }
}
