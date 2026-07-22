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
        'machine_name',
        'application_version',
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
}
