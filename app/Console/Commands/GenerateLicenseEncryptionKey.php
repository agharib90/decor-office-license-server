<?php

namespace App\Console\Commands;

use App\Services\Licensing\OfflineActivationCipher;
use Illuminate\Console\Command;
use RuntimeException;
use SodiumException;

class GenerateLicenseEncryptionKey extends Command
{
    protected $signature = 'license:generate-encryption-key
        {--force : Replace an existing encryption key pair}';

    protected $description =
        'Generate the X25519 offline activation encryption key pair';

    public function handle(): int
    {
        $privatePath = (string) config(
            'license.offline.encryption.private_key_path',
        );
        $publicPath = (string) config(
            'license.offline.encryption.public_key_path',
        );

        if ($privatePath === '' || $publicPath === '') {
            $this->error(
                'Offline activation encryption key paths are not configured.',
            );

            return self::FAILURE;
        }

        if ($privatePath === $publicPath) {
            $this->error(
                'Private and public encryption key paths must differ.',
            );

            return self::FAILURE;
        }

        if (
            ! $this->option('force')
            && (is_file($privatePath) || is_file($publicPath))
        ) {
            $this->error(
                'An encryption key already exists. Use --force only for an intentional key rotation.',
            );

            return self::FAILURE;
        }

        try {
            $keyPair = sodium_crypto_box_keypair();
            $privateKey =
                sodium_crypto_box_secretkey($keyPair);
            $publicKey =
                sodium_crypto_box_publickey($keyPair);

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
                'The offline activation encryption key pair could not be generated.',
            );

            report($exception);

            return self::FAILURE;
        }

        $cipher = app(OfflineActivationCipher::class);

        $this->info(
            'X25519 offline activation encryption key pair generated.',
        );
        $this->line('Key ID: '.$cipher->keyId());
        $this->line(
            'Public key (Base64): '
            .$cipher->publicKeyBase64(),
        );
        $this->line('Private key path: '.$privatePath);
        $this->line(
            'The private encryption key value was not printed.',
        );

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
                'Could not create the encryption key directory.',
            );
        }

        $temporary =
            $path.'.tmp-'.bin2hex(random_bytes(6));

        if (
            file_put_contents(
                $temporary,
                $contents,
                LOCK_EX,
            ) === false
        ) {
            throw new RuntimeException(
                'Could not write an encryption key file.',
            );
        }

        @chmod($temporary, $permissions);

        if (! rename($temporary, $path)) {
            @unlink($temporary);

            throw new RuntimeException(
                'Could not move an encryption key into place.',
            );
        }

        @chmod($path, $permissions);
    }
}
