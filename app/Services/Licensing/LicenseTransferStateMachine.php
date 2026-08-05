<?php

namespace App\Services\Licensing;

use App\Exceptions\CommercialLicenseException;
use App\Models\LicenseTransferRequest;

class LicenseTransferStateMachine
{
    public const REQUESTED = 'requested';

    public const IDENTITY_VERIFIED = 'identity_verified';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const OLD_REVOCATION_PENDING = 'old_revocation_pending';

    public const NEW_ISSUED = 'new_issued';

    public const OFFLINE_EXPIRY_PENDING = 'offline_expiry_pending';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    private const TRANSITIONS = [
        self::REQUESTED => [self::IDENTITY_VERIFIED, self::REJECTED, self::CANCELLED, self::EXPIRED],
        self::IDENTITY_VERIFIED => [self::APPROVED, self::REJECTED, self::CANCELLED, self::EXPIRED],
        self::APPROVED => [self::OLD_REVOCATION_PENDING],
        self::OLD_REVOCATION_PENDING => [self::NEW_ISSUED, self::OFFLINE_EXPIRY_PENDING],
        self::NEW_ISSUED => [self::COMPLETED],
        self::OFFLINE_EXPIRY_PENDING => [self::COMPLETED],
    ];

    public function transition(LicenseTransferRequest $transfer, string $to): void
    {
        if (! in_array($to, self::TRANSITIONS[$transfer->status] ?? [], true)) {
            throw new CommercialLicenseException(
                'TRANSFER_STATE_INVALID',
                "Transfer cannot move from {$transfer->status} to {$to}.",
                409,
            );
        }

        $transfer->forceFill(['status' => $to])->save();
    }

    public function isTerminal(string $status): bool
    {
        return in_array($status, [
            self::COMPLETED, self::REJECTED, self::FAILED,
            self::EXPIRED, self::CANCELLED,
        ], true);
    }
}
