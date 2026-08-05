<?php

declare(strict_types=1);

use App\Models\LicenseTransferRequest;
use App\Models\User;
use App\Services\Licensing\LicenseTransferService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$transferId = $argv[1] ?? '';
$password = 'synthetic-transfer-password';
$operator = User::query()->updateOrCreate(
    ['email' => 'synthetic-transfer-operator@example.invalid'],
    [
        'name' => 'Synthetic E2E Transfer Operator',
        'password' => Hash::make($password),
        'role' => User::ROLE_ADMIN,
        'is_active' => true,
        'must_change_password' => false,
        'vendor_permissions' => [
            User::PERMISSION_TRANSFER_REVIEW,
            User::PERMISSION_TRANSFER_APPROVE,
        ],
    ],
);
$transfer = LicenseTransferRequest::query()->where('transfer_id', $transferId)->sole();
$result = $app->make(LicenseTransferService::class)->approve($transfer, $operator, $password);

if (($result['installation_id'] ?? null) !== $transfer->newInstallation()->value('installation_id')) {
    fwrite(STDERR, "Transfer result did not target the replacement installation.\n");
    exit(1);
}

fwrite(STDOUT, "Synthetic transfer approved atomically.\n");
