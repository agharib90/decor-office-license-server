<?php

namespace App\Http\Controllers;

use App\Exceptions\CommercialLicenseException;
use App\Models\LicenseTransferRequest;
use App\Models\User;
use App\Services\Licensing\LicenseTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LicenseTransferController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeActor($request, User::PERMISSION_TRANSFER_REVIEW);

        return view('vendor.transfers.index', [
            'transfers' => LicenseTransferRequest::query()
                ->with(['license.customer', 'oldInstallation', 'newInstallation'])
                ->latest('requested_at')
                ->paginate(25),
        ]);
    }

    public function show(Request $request, LicenseTransferRequest $transfer): View
    {
        $this->authorizeActor($request, User::PERMISSION_TRANSFER_REVIEW);
        $transfer->load(['license.customer', 'oldInstallation', 'newInstallation', 'approver']);

        return view('vendor.transfers.show', compact('transfer'));
    }

    public function approve(Request $request, LicenseTransferRequest $transfer, LicenseTransferService $transfers): RedirectResponse
    {
        $actor = $this->authorizeActor($request, User::PERMISSION_TRANSFER_APPROVE);
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'acknowledge_offline_limitation' => ['nullable', 'boolean'],
        ]);

        try {
            $transfers->approve($transfer, $actor, $data['current_password'], [
                'acknowledge_offline_limitation' => (bool) ($data['acknowledge_offline_limitation'] ?? false),
            ]);
        } catch (CommercialLicenseException $exception) {
            return back()->withErrors(['transfer' => $exception->getMessage()]);
        }

        return back()->with('success', 'Transfer approved and destination authority issued.');
    }

    public function reject(Request $request, LicenseTransferRequest $transfer, LicenseTransferService $transfers): RedirectResponse
    {
        $actor = $this->authorizeActor($request, User::PERMISSION_TRANSFER_APPROVE);
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $transfers->reject($transfer, $actor, $data['current_password'], $data['reason']);
        } catch (CommercialLicenseException $exception) {
            return back()->withErrors(['transfer' => $exception->getMessage()]);
        }

        return back()->with('success', 'Transfer rejected.');
    }

    private function authorizeActor(Request $request, string $permission): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->hasVendorPermission($permission), 403);

        return $actor;
    }
}
