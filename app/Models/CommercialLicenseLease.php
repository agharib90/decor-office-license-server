<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommercialLicenseLease extends Model
{
    protected $table = 'license_leases';

    protected $fillable = [
        'lease_id',
        'license_id',
        'license_installation_id',
        'sequence',
        'epoch',
        'status',
        'request_id',
        'request_hash',
        'issued_at',
        'valid_from',
        'valid_until',
        'next_check_at',
        'revoked_at',
        'is_current',
        'response_envelope',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'epoch' => 'integer',
            'issued_at' => 'immutable_datetime',
            'valid_from' => 'immutable_datetime',
            'valid_until' => 'immutable_datetime',
            'next_check_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'is_current' => 'boolean',
            'response_envelope' => 'array',
        ];
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(
            LicenseInstallation::class,
            'license_installation_id',
        );
    }
}
