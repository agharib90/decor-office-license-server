<?php

namespace App\Console\Commands;

use App\Services\Licensing\LicenseLeaseSigner;
use Illuminate\Console\Command;
use RuntimeException;
use SodiumException;

class GenerateLicenseSigningKey extends Command
{
    protected $signature = 'license:generate-signing-key
        {--force : Replace an existing signing key pair}';

    protected $description =
        'Generate the Ed25519 license signing key pair';

    public function handle(): int
    {
        $privatePath = (string) config(
            'license.signing.private_key_path',
        );
        $publicPath = (string) config(
            'license.signing.public_key_path',
        );

        if ($privatePath === '' || $publicPath === '') {
            $this->error('Signing key paths are not configured.');

            return self::FAILURE;
        }

        if ($privatePath === $publicPath) {
            $this->error(
                'Private and public signing key paths must differ.',
            );

            return self::FAILURE;
        }

        if (
            ! $this->option('force')
            && (is_file($privatePath) || is_file($publicPath))
        ) {
            $this->error(
                'A signing key already exists. Use --force only for an intentional key rotation.',
            );

            return self::FAILURE;
        }

        try {
            $keyPair = sodium_crypto_sign_keypair();
            $privateKey = sodium_crypto_sign_secretkey($keyPair);
            $publicKey = sodium_crypto_sign_publickey($keyPair);

            $this->writeKey(
                $privatePath,
                base64_encode($privateKey).PHP_EOL,
                0600,
            );

            $this->writeKey(
                $publicPath,
                base64_encode($publicKey).PHP_EOL,
                0644,
            );
        } catch (
            RuntimeException
            | SodiumException $exception
        ) {
            $this->error(
                'The signing key pair could not be generated.',
            );

            report($exception);

            return self::FAILURE;
        }

        $signer = app(LicenseLeaseSigner::class);

        $this->info('Ed25519 signing key pair generated.');
        $this->line('Key ID: '.$signer->keyId());
        $this->line(
            'Public key (Base64): '.$signer->publicKeyBase64(),
        );
        $this->line('Private key path: '.$privatePath);
        $this->line('The private key value was not printed.');

        return self::SUCCESS;
    }

    private function writeKey(
        string $path,
        string $contents,
        int $permissions,
    ): void {
        $directory = dirname($path);

        if (
            ! is_dir($directory)
            && ! mkdir($directory, 0700, true)
            && ! is_dir($directory)
        ) {
            throw new RuntimeException(
                'Could not create the signing key directory.',
            );
        }

        $temporary = $path.'.tmp-'.bin2hex(random_bytes(6));

        if (
            file_put_contents(
                $temporary,
                $contents,
                LOCK_EX,
            ) === false
        ) {
            throw new RuntimeException(
                'Could not write a signing key file.',
            );
        }

        @chmod($temporary, $permissions);

        if (! rename($temporary, $path)) {
            @unlink($temporary);

            throw new RuntimeException(
                'Could not move a signing key into place.',
            );
        }

        @chmod($path, $permissions);
    }
}
