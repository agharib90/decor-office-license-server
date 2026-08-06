<?php

namespace App\Services\Licensing;

use App\Models\LicenseInstallation;
use Illuminate\Support\Facades\DB;

class LicenseAuthorityRevisionService
{
    public function next(LicenseInstallation $installation): int
    {
        return DB::transaction(function () use ($installation): int {
            $locked = LicenseInstallation::query()
                ->whereKey($installation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $revision = max(0, (int) $locked->authority_revision) + 1;

            $locked->forceFill([
                'authority_revision' => $revision,
            ])->save();

            $installation->setAttribute('authority_revision', $revision);

            return $revision;
        }, 3);
    }
}