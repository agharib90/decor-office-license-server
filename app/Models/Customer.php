<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'customer_code',
        'name',
        'contact_name',
        'email',
        'phone',
        'alternate_phone',
        'tax_number',
        'address',
        'notes',
        'status',
    ];

    public function licenses(): HasMany
    {
        return $this->hasMany(License::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(LicenseEvent::class);
    }
}