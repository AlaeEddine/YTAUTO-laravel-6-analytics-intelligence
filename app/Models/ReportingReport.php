<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Rapport Reporting telecharge (CSV) ; backfill = NOUVEL id, periodes identiques. */
class ReportingReport extends Model
{
    protected $table = 'l6_reporting_reports';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['start_time' => 'datetime', 'end_time' => 'datetime', 'api_create_time' => 'datetime', 'downloaded_at' => 'datetime'];
    }
}
