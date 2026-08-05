<?php

namespace Tests\Unit\Contracts;

use App\Services\Licensing\LicenseLeaseSigner;
use Illuminate\Support\Str;
use Tests\TestCase;

class V2SignedEnvelopeProducerTest extends TestCase
{
    public function test_server_output_matches_the_shared_signed_fixture(): void
    {
        $response = json_decode(
            file_get_contents(
                base_path('tests/Contracts/Fixtures/licensing-v2/heartbeat-response.json'),
            ),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $seed = hash(
            'sha256',
            'decor-office-licensing-v2-contract-key',
            true,
        );
        $keyPair = sodium_crypto_sign_seed_keypair($seed);
        $directory = storage_path(
            'framework/testing/v2-contract-signing-'.Str::uuid(),
        );
        $privateKeyPath = $directory.'/private.key';
        $publicKeyPath = $directory.'/public.key';

        mkdir($directory, 0700, true);
        file_put_contents(
            $privateKeyPath,
            base64_encode(sodium_crypto_sign_secretkey($keyPair)),
        );
        file_put_contents(
            $publicKeyPath,
            base64_encode(sodium_crypto_sign_publickey($keyPair)),
        );

        try {
            config([
                'license.signing.private_key_path' => $privateKeyPath,
                'license.signing.public_key_path' => $publicKeyPath,
            ]);

            $this->assertSame(
                $response['lease'],
                app(LicenseLeaseSigner::class)->signV2Envelope(
                    $response['lease']['payload'],
                ),
            );
        } finally {
            @unlink($privateKeyPath);
            @unlink($publicKeyPath);
            @rmdir($directory);
        }
    }
}
