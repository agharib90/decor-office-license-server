<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

class OfflineLicenseIssuance extends Model
{
    public const STATUS_CURRENT = 'current';

    public const STATUS_SUPERSEDED = 'superseded';

    protected $fillable = [
        'issuance_uuid', 'license_id', 'license_installation_id',
        'offline_activation_request_id', 'revision', 'is_current', 'status',
        'filename', 'artifact_path', 'artifact_contents', 'artifact_sha256',
        'payload_sha256', 'snapshot_sha256', 'license_snapshot_json',
        'hardware_identity_snapshot_json', 'signing_key_id', 'issued_by',
        'issued_at', 'issue_reason', 'supersedes_id', 'idempotency_key',
    ];

    protected $hidden = ['artifact_contents', 'hardware_identity_snapshot_json'];

    protected static function booted(): void
    {
        static::creating(function (self $issuance): void {
            $issuance->issuance_uuid ??= (string) Str::uuid();
        });

        static::updating(function (self $issuance): void {
            $allowed = ['is_current', 'status', 'updated_at'];
            $changed = array_keys($issuance->getDirty());

            if (array_diff($changed, $allowed) !== []) {
                throw new LogicException('Issued license artifacts and snapshots are immutable.');
            }
        });

        static::deleting(fn () => throw new LogicException(
            'Issued license artifact history is immutable.',
        ));
    }

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'is_current' => 'boolean',
            'license_snapshot_json' => 'array',
            'hardware_identity_snapshot_json' => 'array',
            'issued_at' => 'datetime',
        ];
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(LicenseInstallation::class, 'license_installation_id');
    }

    public function activationRequest(): BelongsTo
    {
        return $this->belongsTo(OfflineActivationRequest::class, 'offline_activation_request_id');
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }
}
