<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicenseDeviceCredential extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_ROTATED = 'rotated';

    public const STATUS_REVOKED = 'revoked';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'license_installation_id',
        'credential_id',
        'credential_hash',
        'credential_ciphertext',
        'credential_status',
        'issued_at',
        'expires_at',
        'rotated_at',
        'revoked_at',
        'last_authenticated_at',
        'device_fingerprint',
        'device_public_key',
        'device_key_id',
        'metadata',
    ];

    protected $hidden = [
        'credential_hash',
        'credential_ciphertext',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'rotated_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'last_authenticated_at' => 'immutable_datetime',
            'metadata' => 'array',
        ];
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(
            LicenseInstallation::class,
            'license_installation_id',
        );
    }
}
