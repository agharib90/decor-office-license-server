<?php

namespace App\Http\Controllers;

use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\OfflineLicenseIssuance;
use App\Models\User;
use App\Services\Licensing\OfflineLicenseIssuanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LicenseArtifactController extends Controller
{
    public function download(
        Request $request,
        License $license,
        OfflineLicenseIssuance $issuance,
        OfflineLicenseIssuanceService $issuances,
    ): StreamedResponse {
        $this->assertRelated($license, $issuance);
        $contents = $issuances->contents($issuance);

        LicenseEvent::query()->create([
            'customer_id' => $license->customer_id,
            'license_id' => $license->id,
            'license_installation_id' => $issuance->license_installation_id,
            'actor_id' => $request->user()?->id,
            'event_type' => 'license_artifact_downloaded',
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'message' => 'License artifact downloaded.',
            'context' => [
                'issuance_id' => $issuance->issuance_uuid,
                'revision' => $issuance->revision,
                'artifact_sha256' => $issuance->artifact_sha256,
                'license_id' => $license->license_id,
                'installation_id' => $issuance->installation?->installation_id,
            ],
            'occurred_at' => now(),
        ]);

        return response()->streamDownload(
            static function () use ($contents): void {
                echo $contents;
            },
            $issuance->filename,
            [
                'Content-Type' => 'application/json; charset=UTF-8',
                'X-Content-Type-Options' => 'nosniff',
                'X-License-Artifact-Revision' => (string) $issuance->revision,
                'X-License-Artifact-SHA256' => $issuance->artifact_sha256,
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            ],
        );
    }

    public function reissue(
        Request $request,
        License $license,
        OfflineLicenseIssuance $issuance,
        OfflineLicenseIssuanceService $issuances,
    ): RedirectResponse {
        $this->assertRelated($license, $issuance);

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'current_password' => ['required', 'string'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $actor = $request->user();

        abort_unless(
            $actor instanceof User
            && Hash::check($data['current_password'], $actor->password),
            422,
            'Current password confirmation failed.',
        );
        abort_unless($issuance->is_current, 409, 'Only the current revision may be reissued.');
        $issuance->loadMissing(['installation', 'activationRequest']);
        abort_unless(
            $issuance->installation !== null
            && $issuance->activationRequest !== null,
            409,
            'The source activation request is unavailable.',
        );

        $result = $issuances->issue(
            $license,
            $issuance->installation,
            $issuance->activationRequest,
            $actor,
            $data['reason'],
            $data['idempotency_key'],
        );

        $message = $result['created']
            ? 'تم إصدار ملف ترخيص محدّث بنجاح.'
            : 'لا يوجد تغيير فعلي؛ الملف الحالي ما زال صالحًا للتنزيل.';

        return redirect()
            ->route('vendor.licenses.show', $license)
            ->with('success', $message);
    }

    private function assertRelated(
        License $license,
        OfflineLicenseIssuance $issuance,
    ): void {
        abort_unless($issuance->license_id === $license->id, 404);
    }
}
