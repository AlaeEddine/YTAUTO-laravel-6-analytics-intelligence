<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Journal des evenements API Google Analytics/Reporting/OAuth (secrets expurges). */
class ApiEvent extends Model
{
    protected $table = 'l6_api_events';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
