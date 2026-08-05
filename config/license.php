<?php

return [
    'lease' => [
        'issuer' => env(
            'LICENSE_LEASE_ISSUER',
            'decor-office-license-server',
        ),
        'days' => (int) env('LICENSE_LEASE_DAYS', 14),
    ],

    'signing' => [
        'algorithm' => 'Ed25519',
        'private_key_path' => env(
            'LICENSE_PRIVATE_KEY_PATH',
            storage_path(
                'app/private/license-signing/private.key',
            ),
        ),
        'public_key_path' => env(
            'LICENSE_PUBLIC_KEY_PATH',
            storage_path(
                'app/private/license-signing/public.key',
            ),
        ),
    ],

    'keys' => [],

    'key_registry_state_file' => env(
        'LICENSE_KEY_REGISTRY_STATE_FILE',
        'private/license-key-registry.json',
    ),

    'offline' => ['format_version' => (int) env(
        'LICENSE_OFFLINE_FORMAT_VERSION',
        1,
    ),
        'default_deployment_mode' => env(
            'LICENSE_DEFAULT_DEPLOYMENT_MODE',
            'local_hardware',
        ),
        'encryption' => [
            'algorithm' => 'X25519-SealedBox',
            'private_key_path' => env(
                'LICENSE_ENCRYPTION_PRIVATE_KEY_PATH',
                storage_path(
                    'app/private/license-encryption/private.key',
                ),
            ),
            'public_key_path' => env(
                'LICENSE_ENCRYPTION_PUBLIC_KEY_PATH',
                storage_path(
                    'app/private/license-encryption/public.key',
                ),
            ),
        ],
    ],

    'v2' => [
        'device_timestamp_skew_seconds' => (int) env(
            'LICENSE_V2_DEVICE_TIMESTAMP_SKEW_SECONDS',
            300,
        ),
        'lease_days' => (int) env('LICENSE_V2_LEASE_DAYS', 14),
        'next_check_hours' => (int) env(
            'LICENSE_V2_NEXT_CHECK_HOURS',
            24,
        ),
        'credential_ttl_days' => (int) env(
            'LICENSE_V2_CREDENTIAL_TTL_DAYS',
            0,
        ),
    ], ];
