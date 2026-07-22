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
];
