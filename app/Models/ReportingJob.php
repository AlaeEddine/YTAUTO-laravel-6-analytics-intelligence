<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Job YouTube Reporting API declare pour une chaine. */
class ReportingJob extends Model
{
    protected $table = 'l6_reporting_jobs';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_checked_at' => 'datetime'];
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ReportingReport::class, 'reporting_job_id');
    }
}
