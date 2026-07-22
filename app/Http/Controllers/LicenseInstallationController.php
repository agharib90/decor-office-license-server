<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLicenseInstallationRequest;
use App\Models\License;
use App\Models\LicenseEvent;
use App\Models\LicenseInstallation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LicenseInstallationController extends Controller
{
    private const STATUS_LABELS = [
        LicenseInstallation::STATUS_ACTIVE => 'نشط',
        LicenseInstallation::STATUS_DISABLED => 'معطّل',
        LicenseInstallation::STATUS_REVOKED => 'ملغى',
        LicenseInstallation::STATUS_TRANSFERRED => 'منقول',
    ];

    public function create(License $license): View
    {
        $license->load(['customer', 'product']);

        return view('vendor.installations.create', compact('license'));
    }

    public function store(
        StoreLicenseInstallationRequest $request,
        License $license,
    ): RedirectResponse {
        $data = $request->validated();

        $installation = DB::transaction(function () use ($data, $request, $license): LicenseInstallation {
            $installation = $license->installations()->create([
                'installation_id' => (string) Str::uuid(),
                'status' => LicenseInstallation::STATUS_ACTIVE,
                'machine_name' => $data['machine_name'],
                'application_version' => $data['application_version'] ?? null,
                'last_ip_address' => $data['last_ip_address'] ?? null,
                'activated_at' => now(),
            ]);

            $this->recordEvent(
                $installation,
                $request,
                'installation.created',
                'تم تسجيل التثبيت يدويًا من بوابة البائع.',
                ['after' => $this->snapshot($installation)],
            );

            return $installation;
        });

        return redirect()
            ->route('vendor.installations.show', $installation)
            ->with('success', 'تم تسجيل التثبيت بنجاح.');
    }

    public function show(LicenseInstallation $installation): View
    {
        $installation->load([
            'license.customer',
            'license.product',
            'events' => fn ($query) => $query
                ->with('actor')
                ->latest('occurred_at')
                ->limit(30),
        ]);

        return view('vendor.installations.show', [
            'installation' => $installation,
            'statusLabels' => self::STATUS_LABELS,
        ]);
    }

    public function disable(
        Request $request,
        LicenseInstallation $installation,
    ): RedirectResponse {
        return $this->transition(
            $request,
            $installation,
            [LicenseInstallation::STATUS_ACTIVE],
            LicenseInstallation::STATUS_DISABLED,
            'installation.disabled',
            'تم تعطيل التثبيت من بوابة البائع.',
            'تم تعطيل التثبيت.',
        );
    }

    public function reactivate(
        Request $request,
        LicenseInstallation $installation,
    ): RedirectResponse {
        return $this->transition(
            $request,
            $installation,
            [LicenseInstallation::STATUS_DISABLED],
            LicenseInstallation::STATUS_ACTIVE,
            'installation.reactivated',
            'تمت إعادة تنشيط التثبيت من بوابة البائع.',
            'تمت إعادة تنشيط التثبيت.',
        );
    }

    public function revoke(
        Request $request,
        LicenseInstallation $installation,
    ): RedirectResponse {
        return $this->transition(
            $request,
            $installation,
            [
                LicenseInstallation::STATUS_ACTIVE,
                LicenseInstallation::STATUS_DISABLED,
            ],
            LicenseInstallation::STATUS_REVOKED,
            'installation.revoked',
            'تم إلغاء التثبيت نهائيًا من بوابة البائع.',
            'تم إلغاء التثبيت.',
        );
    }

    private function transition(
        Request $request,
        LicenseInstallation $installation,
        array $allowedFrom,
        string $targetStatus,
        string $eventType,
        string $message,
        string $successMessage,
    ): RedirectResponse {
        if (! in_array($installation->status, $allowedFrom, true)) {
            return back()->withErrors([
                'installation' => 'لا يمكن تنفيذ هذا الإجراء من حالة التثبيت الحالية.',
            ]);
        }

        DB::transaction(function () use (
            $request,
            $installation,
            $targetStatus,
            $eventType,
            $message,
        ): void {
            $before = $this->snapshot($installation);

            $installation->update([
                'status' => $targetStatus,
                'revoked_at' => $targetStatus === LicenseInstallation::STATUS_REVOKED
                    ? now()
                    : null,
            ]);

            $installation->refresh();

            $this->recordEvent(
                $installation,
                $request,
                $eventType,
                $message,
                [
                    'before' => $before,
                    'after' => $this->snapshot($installation),
                ],
            );
        });

        return back()->with('success', $successMessage);
    }

    private function snapshot(LicenseInstallation $installation): array
    {
        return [
            'installation_id' => $installation->installation_id,
            'status' => $installation->status,
            'machine_name' => $installation->machine_name,
            'application_version' => $installation->application_version,
            'last_ip_address' => $installation->last_ip_address,
            'activated_at' => $installation->activated_at?->toIso8601String(),
            'first_seen_at' => $installation->first_seen_at?->toIso8601String(),
            'last_seen_at' => $installation->last_seen_at?->toIso8601String(),
            'revoked_at' => $installation->revoked_at?->toIso8601String(),
        ];
    }

    private function recordEvent(
        LicenseInstallation $installation,
        Request $request,
        string $eventType,
        string $message,
        array $context,
    ): void {
        LicenseEvent::query()->create([
            'customer_id' => $installation->license->customer_id,
            'license_id' => $installation->license_id,
            'license_installation_id' => $installation->id,
            'actor_id' => $request->user()?->id,
            'event_type' => $eventType,
            'outcome' => LicenseEvent::OUTCOME_SUCCESS,
            'source' => LicenseEvent::SOURCE_PORTAL,
            'request_id' => (string) Str::uuid(),
            'ip_address' => $request->ip(),
            'message' => $message,
            'context' => array_merge([
                'installation_id' => $installation->installation_id,
            ], $context),
            'occurred_at' => now(),
        ]);
    }
}
