<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IngestionReceipt extends Model
{
    protected $table = 'l6_ingestion_receipts';
    protected $guarded = [];
    protected $casts = [
        'meta' => 'array',
        'received_at' => 'datetime',
    ];
}
