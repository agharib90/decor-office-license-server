<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class License extends Model
{
    public const MODEL_SUBSCRIPTION = 'subscription';

    public const MODEL_PERPETUAL = 'perpetual';

    public const STATUS_TRIAL = 'trial';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_GRACE = 'grace';

    public const STATUS_READ_ONLY = 'read_only';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'license_id',
        'customer_id',
        'product_id',
        'plan_id',
        'license_model',
        'status',
        'max_users',
        'starts_at',
        'expires_at',
        'grace_ends_at',
        'maintenance_expires_at',
        'version_entitlement',
        'last_issued_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'max_users' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'maintenance_expires_at' => 'datetime',
            'last_issued_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function modules(): BelongsToMany
    {
        return $this->belongsToMany(Module::class)
            ->withTimestamps();
    }

    public function installations(): HasMany
    {
        return $this->hasMany(LicenseInstallation::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(LicenseEvent::class);
    }
}