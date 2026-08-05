<?php

namespace App\Http\Controllers\Api\V2;

use App\Exceptions\CommercialLicenseException;
use App\Exceptions\LicenseSigningException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\ActivateLicenseV2Request;
use App\Http\Requests\Api\V2\DeactivateLicenseV2Request;
use App\Http\Requests\Api\V2\HeartbeatLicenseV2Request;
use App\Services\Licensing\CommercialLicenseLifecycleService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Throwable;

class CommercialLicenseController extends Controller
{
    public function activate(
        ActivateLicenseV2Request $request,
        CommercialLicenseLifecycleService $lifecycle,
    ): JsonResponse {
        return $this->execute(
            $request->validated()['request_id'],
            fn (): array => $lifecycle->activate(
                $request,
                $request->validated(),
            ),
        );
    }

    public function heartbeat(
        HeartbeatLicenseV2Request $request,
        CommercialLicenseLifecycleService $lifecycle,
    ): JsonResponse {
        return $this->execute(
            $request->validated()['request_id'],
            fn (): array => $lifecycle->heartbeat(
                $request,
                $request->validated(),
            ),
        );
    }

    public function deactivate(
        DeactivateLicenseV2Request $request,
        CommercialLicenseLifecycleService $lifecycle,
    ): JsonResponse {
        return $this->execute(
            $request->validated()['request_id'],
            fn (): array => $lifecycle->deactivate(
                $request,
                $request->validated(),
            ),
        );
    }

    /** @param callable():array<string,mixed> $operation */
    private function execute(
        string $requestId,
        callable $operation,
    ): JsonResponse {
        try {
            $result = $operation();
        } catch (CommercialLicenseException $exception) {
            return $this->failure(
                $requestId,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->httpStatus,
                $exception->retryable,
                $exception->fields,
            );
        } catch (LicenseSigningException $exception) {
            report($exception);

            return $this->failure(
                $requestId,
                'SIGNING_UNAVAILABLE',
                'The licensing signing service is unavailable.',
                503,
                true,
            );
        } catch (QueryException $exception) {
            report($exception);

            return $this->failure(
                $requestId,
                'CONCURRENT_REQUEST_CONFLICT',
                'The licensing request conflicted with a concurrent update.',
                409,
                true,
            );
        } catch (Throwable $exception) {
            report($exception);

            return $this->failure(
                $requestId,
                'CONTROL_PLANE_UNAVAILABLE',
                'The licensing control plane is temporarily unavailable.',
                503,
                true,
            );
        }

        $headers = ['X-License-Request-ID' => $requestId];

        if ($result['replayed']) {
            $headers['X-Idempotent-Replay'] = 'true';
        }

        return response()->json(
            $result['body'],
            $result['status'],
            $headers,
        );
    }

    /** @param array<string,mixed> $fields */
    private function failure(
        string $requestId,
        string $code,
        string $message,
        int $status,
        bool $retryable,
        array $fields = [],
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'request_id' => $requestId,
            'error' => [
                'code' => $code,
                'message' => $message,
                'fields' => $fields,
                'retryable' => $retryable,
            ],
        ], $status, ['X-License-Request-ID' => $requestId]);
    }
}
