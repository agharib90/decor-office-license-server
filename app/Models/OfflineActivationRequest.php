<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfflineActivationRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    protected $fillable = [
        'request_id',
        'installation_id',
        'product_id',
        'imported_by',
        'status',
        'deployment_mode',
        'machine_name',
        'application_version',
        'device_fingerprint',
        'device_public_key',
        'file_sha256',
        'generated_at',
        'imported_at',
        'payload',
        'license_id',
        'license_installation_id',
        'issued_by',
        'issued_at',
        'license_filename',
        'license_file_sha256',
        'issued_file_contents',
        'rebind_status',
        'rebind_license_id',
        'rebind_old_installation_id',
        'hardware_match_json',
        'rebind_reason',
        'rebind_reviewed_by',
        'rebind_reviewed_at',
        'rebind_idempotency_key',
    ];

    protected $hidden = [
        'device_public_key',
        'payload',
        'issued_file_contents',
        'rebind_status',
        'rebind_license_id',
        'rebind_old_installation_id',
        'hardware_match_json',
        'rebind_reason',
        'rebind_reviewed_by',
        'rebind_reviewed_at',
        'rebind_idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
            'imported_at' => 'datetime',
            'payload' => 'array',
            'issued_at' => 'datetime',
            'hardware_match_json' => 'array',
            'rebind_reviewed_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function importedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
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

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function issuances(): HasMany
    {
        return $this->hasMany(OfflineLicenseIssuance::class);
    }
}
