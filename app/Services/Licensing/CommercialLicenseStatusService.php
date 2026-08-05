<?php

namespace App\Services\Licensing;

use App\Models\Customer;
use App\Models\License;
use App\Models\LicenseInstallation;

class CommercialLicenseStatusService
{
    public function leaseStatus(
        License $license,
        LicenseInstallation $installation,
    ): string {
        if (
            $installation->status !== LicenseInstallation::STATUS_ACTIVE
            || in_array($license->status, [
                License::STATUS_REVOKED,
                License::STATUS_EXPIRED,
            ], true)
            || ($license->expires_at !== null && $license->expires_at->isPast())
        ) {
            return License::STATUS_REVOKED;
        }

        if (
            $license->customer?->status !== Customer::STATUS_ACTIVE
            || ! $license->product?->is_active
            || $license->status === License::STATUS_SUSPENDED
        ) {
            return License::STATUS_SUSPENDED;
        }

        return License::STATUS_ACTIVE;
    }
}
