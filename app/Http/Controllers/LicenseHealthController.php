<?php

namespace App\Http\Controllers;

use App\Models\LicenseOperationState;
use App\Services\Licensing\SigningKeyRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class LicenseHealthController extends Controller
{
    public function live(): JsonResponse
    {
        return response()->json(['status' => 'ok', 'service' => 'license-control-plane']);
    }

    public function ready(SigningKeyRegistry $keys): JsonResponse
    {
        $checks = ['database' => 'unavailable', 'signing_key' => 'unavailable', 'scheduler' => 'unknown'];
        try {
            DB::select('select 1');
            $checks['database'] = 'ready';
        } catch (Throwable) {
            // Intentionally expose only component state.
        }
        try {
            $keys->active();
            $checks['signing_key'] = 'ready';
        } catch (Throwable) {
            // Never expose key identifiers or exception messages.
        }
        $last = LicenseOperationState::query()->where('operation', 'queue-scheduler-health')->first();
        if ($last?->last_succeeded_at?->gte(now()->subMinutes((int) config('license.operations.health_stale_minutes', 20)))) {
            $checks['scheduler'] = 'ready';
        } elseif ($last !== null) {
            $checks['scheduler'] = 'stale';
        }
        $ready = $checks['database'] === 'ready' && $checks['signing_key'] === 'ready';

        return response()->json(['status' => $ready ? 'ready' : 'not_ready', 'checks' => $checks], $ready ? 200 : 503);
    }
}
