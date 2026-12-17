<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Metriques par type d'appareil (MOBILE/DESKTOP/TV...) - donnees API. */
class DeviceMetric extends Model
{
    protected $table = 'l6_device_metrics';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['captured_on' => 'date', 'raw' => 'array'];
    }
}
