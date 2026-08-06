<?php

declare(strict_types=1);

$clientRoot = $argv[1] ?? dirname(__DIR__, 3).'/decor-office/decor-office';
$paths = [
    'tests/Contracts/Fixtures/licensing-v2/README.md',
    'tests/Contracts/Fixtures/licensing-v2/heartbeat-request.json',
    'tests/Contracts/Fixtures/licensing-v2/heartbeat-response.json',
    'tests/Contracts/Fixtures/licensing-v2/error-response.json',
    'tests/Contracts/Fixtures/licensing-v2/canonical-json-vector.json',
    'tests/Contracts/Fixtures/licensing-v2/synthetic-ed25519-public.key',
    'tests/Contracts/Schemas/licensing-v2/heartbeat-request.schema.json',
    'tests/Contracts/Schemas/licensing-v2/heartbeat-response.schema.json',
    'tests/Contracts/Schemas/licensing-v2/error-response.schema.json',
    'tests/Contracts/Fixtures/licensing-recovery/hardware-identity.json',
    'tests/Contracts/Schemas/licensing-recovery/hardware-identity.schema.json',
];
$failures = [];

foreach ($paths as $path) {
    $clientPath = rtrim($clientRoot, '/\\').'/'.$path;

    if (! is_file($path) || ! is_file($clientPath)) {
        $failures[] = "Missing contract file: {$path}";

        continue;
    }

    if (! hash_equals(hash_file('sha256', $path), hash_file('sha256', $clientPath))) {
        $failures[] = "Contract copies differ: {$path}";
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures)."\n");
    exit(1);
}

fwrite(STDOUT, 'Contract copies are byte-identical: '.count($paths)." files.\n");
