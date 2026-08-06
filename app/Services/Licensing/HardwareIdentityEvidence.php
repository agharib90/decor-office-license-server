<?php

namespace App\Services\Licensing;

use InvalidArgumentException;

class HardwareIdentityEvidence
{
    public const COMPONENTS = [
        'product_uuid', 'board_serial', 'bios_serial',
        'system_disk_serial', 'machine_id',
    ];

    public function normalize(mixed $evidence): array
    {
        if (! is_array($evidence) || array_is_list($evidence)) {
            throw new InvalidArgumentException('Hardware identity evidence must be an object.');
        }

        $allowed = ['schema_version', 'provider', 'provider_version', 'platform', 'components'];

        if (array_diff(array_keys($evidence), $allowed) !== []) {
            throw new InvalidArgumentException('Hardware identity evidence contains an unexpected field.');
        }

        if (
            ($evidence['schema_version'] ?? null) !== 1
            || ! is_string($evidence['provider'] ?? null)
            || preg_match('/\A[a-z0-9_-]{1,40}\z/', $evidence['provider']) !== 1
            || ! is_string($evidence['provider_version'] ?? null)
            || mb_strlen($evidence['provider_version']) > 40
            || ! in_array($evidence['platform'] ?? null, ['windows', 'linux', 'unknown'], true)
            || ! is_array($evidence['components'] ?? null)
            || array_is_list($evidence['components'])
            || array_diff(array_keys($evidence['components']), self::COMPONENTS) !== []
        ) {
            throw new InvalidArgumentException('Hardware identity evidence is invalid.');
        }

        $components = [];

        foreach (self::COMPONENTS as $name) {
            $value = $evidence['components'][$name] ?? null;

            if ($value !== null && (! is_string($value) || preg_match('/\A[a-f0-9]{64}\z/', $value) !== 1)) {
                throw new InvalidArgumentException('Hardware identity components must contain SHA-256 hashes only.');
            }

            $components[$name] = $value;
        }

        return [
            'schema_version' => 1,
            'provider' => $evidence['provider'],
            'provider_version' => $evidence['provider_version'],
            'platform' => $evidence['platform'],
            'components' => $components,
        ];
    }
}
