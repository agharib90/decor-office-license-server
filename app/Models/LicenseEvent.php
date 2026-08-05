<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

class LicenseEvent extends Model
{
    public const OUTCOME_SUCCESS = 'success';

    public const OUTCOME_FAILURE = 'failure';

    public const OUTCOME_INFO = 'info';

    public const SOURCE_PORTAL = 'portal';

    public const SOURCE_API = 'api';

    public const SOURCE_SYSTEM = 'system';

    protected $fillable = [
        'event_uuid',
        'customer_id',
        'license_id',
        'license_uuid',
        'license_installation_id',
        'installation_uuid',
        'actor_id',
        'event_type',
        'outcome',
        'source',
        'request_id',
        'correlation_id',
        'ip_address',
        'user_agent',
        'message',
        'context',
        'before_state',
        'after_state',
        'previous_hash',
        'event_hash',
        'occurred_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (LicenseEvent $event): void {
            $event->event_uuid ??= (string) Str::uuid();
            $event->occurred_at ??= now();
            $event->request_id ??= app()->bound('request') ? request()->header('X-Request-ID') : null;
            $candidate = app()->bound('request') ? request()->header('X-Correlation-ID') : null;
            $event->correlation_id ??= is_string($candidate) && Str::isUuid($candidate)
                ? $candidate : (string) Str::uuid();
            $event->ip_address ??= app()->bound('request') ? request()->ip() : null;
            $event->user_agent ??= app()->bound('request') ? request()->userAgent() : null;
            $event->actor_id ??= auth()->id();
            $event->license_uuid ??= $event->license_id
                ? License::query()->whereKey($event->license_id)->value('license_id') : null;
            $event->installation_uuid ??= $event->license_installation_id
                ? LicenseInstallation::query()->whereKey($event->license_installation_id)->value('installation_id') : null;
            $context = is_array($event->context) ? $event->context : [];
            $event->before_state ??= $context['before'] ?? $context['old_before'] ?? null;
            $event->after_state ??= $context['after'] ?? $context['new_after'] ?? null;
            $event->previous_hash ??= static::query()->latest('id')->value('event_hash');
            $event->event_hash ??= hash('sha256', json_encode([
                'event_uuid' => $event->event_uuid,
                'previous_hash' => $event->previous_hash,
                'correlation_id' => $event->correlation_id,
                'event_type' => $event->event_type,
                'outcome' => $event->outcome,
                'source' => $event->source,
                'license_uuid' => $event->license_uuid,
                'installation_uuid' => $event->installation_uuid,
                'actor_id' => $event->actor_id,
                'before_state' => $event->before_state,
                'after_state' => $event->after_state,
                'context' => $context,
                'occurred_at' => $event->occurred_at?->toISOString(),
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        });
        static::updating(fn () => throw new LogicException('License audit events are immutable.'));
        static::deleting(fn () => throw new LogicException('License audit events are immutable.'));
    }

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'before_state' => 'array',
            'after_state' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function scopeForCorrelation(Builder $query, string $correlationId): Builder
    {
        return $query->where('correlation_id', $correlationId)->orderBy('id');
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
