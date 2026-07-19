<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'code',
        'name_ar',
        'name_en',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function modules(): HasMany
    {
        return $this->hasMany(Module::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class)
            ->orderBy('id');
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(License::class);
    }
}