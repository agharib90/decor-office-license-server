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

    'artifacts' => [
        'directory' => 'offline-license-artifacts',
    ],

    'operations' => [
        'stale_installation_days' => (int) env('LICENSE_STALE_INSTALLATION_DAYS', 7),
        'offline_artifact_directory' => 'private/offline-artifacts',
        'offline_artifact_retention_days' => (int) env('LICENSE_OFFLINE_ARTIFACT_RETENTION_DAYS', 90),
        'audit_export_directory' => 'private/audit-exports',
        'key_retirement_warning_days' => (int) env('LICENSE_KEY_RETIREMENT_WARNING_DAYS', 30),
        'health_stale_minutes' => (int) env('LICENSE_OPERATION_HEALTH_STALE_MINUTES', 20),
    ],

    'hardware_identity' => [
        'weights' => [
            'product_uuid' => 40,
            'board_serial' => 30,
            'bios_serial' => 15,
            'system_disk_serial' => 10,
            'machine_id' => 5,
        ],
        'strong_components' => ['product_uuid', 'board_serial'],
        'same_device_threshold' => 0.80,
        'different_device_threshold' => 0.45,
    ],

    'backup' => [
        'directory' => env('LICENSE_BACKUP_DIRECTORY', 'private/backups'),
        'encryption_key_reference' => env('LICENSE_BACKUP_ENCRYPTION_KEY_REFERENCE'),
        'retention_days' => (int) env('LICENSE_BACKUP_RETENTION_DAYS', 35),
        'rpo_hours' => (int) env('LICENSE_BACKUP_RPO_HOURS', 24),
        'rto_hours' => (int) env('LICENSE_BACKUP_RTO_HOURS', 4),
        'offsite_required' => (bool) env('LICENSE_BACKUP_OFFSITE_REQUIRED', true),
    ],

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
            // Bounded previous-key overlap during offline encryption rotation.
            // Entries require key_id, paths, and active/retiring status.
            'keys' => [],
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
