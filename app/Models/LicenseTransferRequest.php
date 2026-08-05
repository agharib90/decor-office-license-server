<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicenseTransferRequest extends Model
{
    protected $fillable = [
        'transfer_id', 'license_id', 'old_installation_id',
        'new_installation_id', 'offline_activation_request_id', 'status',
        'reason', 'evidence', 'requested_at', 'verified_at', 'approved_at',
        'rejected_at', 'expires_at', 'requested_by', 'approved_by',
        'rejected_by', 'idempotency_key', 'request_hash', 'claim_token_hash',
        'claim_token_ciphertext', 'audit_correlation_id', 'failure_code',
        'result_envelope',
    ];

    protected $hidden = ['claim_token_hash', 'claim_token_ciphertext'];

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'result_envelope' => 'array',
            'requested_at' => 'datetime',
            'verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function oldInstallation(): BelongsTo
    {
        return $this->belongsTo(LicenseInstallation::class, 'old_installation_id');
    }

    public function newInstallation(): BelongsTo
    {
        return $this->belongsTo(LicenseInstallation::class, 'new_installation_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
