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

    public const DEPLOYMENT_LOCAL_HARDWARE =
        'local_hardware';

    public const DEPLOYMENT_HOSTED_MANAGED =
        'hosted_managed';

    public const DEPLOYMENT_HOSTED_CUSTOMER_SERVER =
        'hosted_customer_server';

    public const STATUS_TRIAL = 'trial';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_GRACE = 'grace';

    public const STATUS_READ_ONLY = 'read_only';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REVOKED = 'revoked';

    protected $attributes = [
        'deployment_mode' => self::DEPLOYMENT_LOCAL_HARDWARE,
        'max_installations' => 1,
    ];

    protected $fillable = [
        'license_id',
        'customer_id',
        'product_id',
        'plan_id',
        'license_model',
        'deployment_mode',
        'status',
        'max_users',
        'max_installations',
        'starts_at',
        'expires_at',
        'grace_ends_at',
        'maintenance_expires_at',
        'version_entitlement',
        'last_issued_at',
        'metadata',
    ];

    public static function deploymentModes(): array
    {
        return [
            self::DEPLOYMENT_LOCAL_HARDWARE,
            self::DEPLOYMENT_HOSTED_MANAGED,
            self::DEPLOYMENT_HOSTED_CUSTOMER_SERVER,
        ];
    }

    protected function casts(): array
    {
        return [
            'max_users' => 'integer',
            'max_installations' => 'integer',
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
