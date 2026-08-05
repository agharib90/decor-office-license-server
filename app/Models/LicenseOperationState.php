<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LicenseOperationState extends Model
{
    protected $fillable = [
        'operation', 'status', 'started_at', 'finished_at',
        'last_succeeded_at', 'affected_records', 'failure_code', 'details',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'last_succeeded_at' => 'datetime',
            'affected_records' => 'integer',
            'details' => 'array',
        ];
    }
}
