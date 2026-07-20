<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicenseEvent extends Model
{
    public const OUTCOME_SUCCESS = 'success';

    public const OUTCOME_FAILURE = 'failure';

    public const OUTCOME_INFO = 'info';

    public const SOURCE_PORTAL = 'portal';

    public const SOURCE_API = 'api';

    public const SOURCE_SYSTEM = 'system';

    protected $fillable = [
        'customer_id',
        'license_id',
        'license_installation_id',
        'actor_id',
        'event_type',
        'outcome',
        'source',
        'request_id',
        'ip_address',
        'message',
        'context',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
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

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}