<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
    ];

    protected $hidden = [
        'device_public_key',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
            'imported_at' => 'datetime',
            'payload' => 'array',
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
}
