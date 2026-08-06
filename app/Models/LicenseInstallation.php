<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LicenseInstallation extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    public const STATUS_REVOKED = 'revoked';

    public const STATUS_TRANSFERRED = 'transferred';

    protected $fillable = [
        'license_id',
        'installation_id',
        'status',
        'lease_epoch',
        'last_lease_sequence',
        'authority_revision',
        'machine_name',
        'application_version',
        'device_fingerprint',
        'device_public_key',
        'device_key_id',
        'activated_at',
        'first_seen_at',
        'last_seen_at',
        'last_ip_address',
        'revoked_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'lease_epoch' => 'integer',
            'last_lease_sequence' => 'integer',
            'authority_revision' => 'integer',
            'activated_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(LicenseEvent::class);
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(LicenseDeviceCredential::class);
    }

    public function commercialLeases(): HasMany
    {
        return $this->hasMany(CommercialLicenseLease::class);
    }

    public function idempotencyRequests(): HasMany
    {
        return $this->hasMany(LicenseIdempotencyRequest::class);
    }

    public function offlineIssuances(): HasMany
    {
        return $this->hasMany(OfflineLicenseIssuance::class);
    }
}
