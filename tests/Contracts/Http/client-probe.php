<?php

declare(strict_types=1);

[$script, $baseUrl, $fixturePath] = $argv;
$requestBody = file_get_contents($fixturePath);

if ($requestBody === false) {
    fwrite(STDERR, "Could not read the heartbeat fixture.\n");
    exit(2);
}

$context = stream_context_create([
    'http' => [
        'method' => 'POST',
        'header' => implode("\r\n", [
            'Accept: application/json',
            'Content-Type: application/json',
            'X-License-Request-ID: 10000000-0000-4000-8000-000000000001',
            'X-Installation-ID: 20000000-0000-4000-8000-000000000002',
        ]),
        'content' => $requestBody,
        'ignore_errors' => true,
        'timeout' => 15,
    ],
]);
$responseBody = file_get_contents(
    rtrim($baseUrl, '/').'/api/v1/heartbeat',
    false,
    $context,
);
$statusLine = $http_response_header[0] ?? '';
$response = is_string($responseBody)
    ? json_decode($responseBody, true)
    : null;

if (
    ! str_contains($statusLine, ' 422 ')
    || ! is_array($response)
    || ($response['error']['code'] ?? null) !== 'VALIDATION_FAILED'
    || array_key_exists('lease', $response)
    || isset($response['data']['lease'])
) {
    fwrite(STDERR, "Unexpected legacy heartbeat result: {$statusLine}\n");
    fwrite(STDERR, (string) $responseBody."\n");
    exit(1);
}

fwrite(
    STDOUT,
    "Expected mismatch reproduced over isolated real HTTP: HTTP 422, no consumable lease.\n",
);
