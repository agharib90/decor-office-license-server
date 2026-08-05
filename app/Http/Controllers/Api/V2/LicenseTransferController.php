<?php

namespace App\Http\Controllers\Api\V2;

use App\Exceptions\CommercialLicenseException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V2\LicenseTransferStatusV2Request;
use App\Http\Requests\Api\V2\RequestLicenseTransferV2Request;
use App\Services\Licensing\LicenseTransferService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Throwable;

class LicenseTransferController extends Controller
{
    public function store(RequestLicenseTransferV2Request $request, LicenseTransferService $transfers): JsonResponse
    {
        return $this->execute(
            $request->validated()['request_id'],
            fn (): array => $transfers->request($request->validated()),
            202,
        );
    }

    public function status(LicenseTransferStatusV2Request $request, LicenseTransferService $transfers): JsonResponse
    {
        $data = $request->validated();

        return $this->execute(
            $data['request_id'],
            fn (): array => $transfers->status($data['transfer_id'], $data['claim_token']),
        );
    }

    /** @param callable():array<string,mixed> $operation */
    private function execute(string $requestId, callable $operation, int $status = 200): JsonResponse
    {
        try {
            $body = $operation();
        } catch (CommercialLicenseException $exception) {
            return response()->json([
                'success' => false,
                'request_id' => $requestId,
                'error' => [
                    'code' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                    'fields' => $exception->fields,
                    'retryable' => $exception->retryable,
                ],
            ], $exception->httpStatus, ['X-License-Request-ID' => $requestId]);
        } catch (QueryException $exception) {
            report($exception);

            return response()->json([
                'success' => false, 'request_id' => $requestId,
                'error' => ['code' => 'CONCURRENT_REQUEST_CONFLICT', 'message' => 'The transfer conflicted with a concurrent update.', 'fields' => [], 'retryable' => true],
            ], 409, ['X-License-Request-ID' => $requestId]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false, 'request_id' => $requestId,
                'error' => ['code' => 'CONTROL_PLANE_UNAVAILABLE', 'message' => 'The transfer service is temporarily unavailable.', 'fields' => [], 'retryable' => true],
            ], 503, ['X-License-Request-ID' => $requestId]);
        }

        $headers = ['X-License-Request-ID' => $requestId];
        if (($body['replayed'] ?? false) === true) {
            $headers['X-Idempotent-Replay'] = 'true';
        }
        unset($body['replayed']);

        return response()->json($body, $status, $headers);
    }
}
