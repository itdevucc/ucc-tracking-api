<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class TrackingBl extends Model
{
    protected $guarded = [];

    public function containers(): BelongsToMany
    {

        return $this->belongsToMany(TrackingContainer::class, 'tracking_container_bl')
            ->withPivot('tracking_shipment_id', 'first_seen_at', 'last_seen_at');

    }
}
