# Licensing API v2

Base path: `/api/v2`; JSON UTF-8. Requests have UUID `request_id`; responses echo it in `X-License-Request-ID` where applicable. Machine contract: `openapi-v2.yaml`; heartbeat/error JSON Schemas and canonical fixtures are under `tests/Contracts` and synchronized with Decor Office.

| Method and path | Authentication | Success | Purpose |
|---|---|---:|---|
| `POST /activate` | License lookup + device public key | 200 | Bind installation; sealed credential, signed document, first lease |
| `POST /heartbeat` | Device HMAC headers | 200 | Validate checkpoint and persist next lease |
| `POST /deactivate` | Device HMAC headers | 200 | Revoke credential/current lease and disable installation |
| `POST /transfers` | Evidence + idempotency; approval is separate | 202 | Create replacement request and claim token |
| `POST /transfers/status` | Transfer ID + claim token | 200 | Poll reviewed state; receive completed result |

Health endpoints: `/api/health/live` and `/api/health/ready`.

## Fields and authentication

`schema_version` is exactly 2. UUIDs normalize lowercase; `client_time` is ISO-8601. Activation requires installation/license/product, X25519 public key/key ID, SHA-256 fingerprint. Heartbeat/deactivate require current lease UUID, sequence, epoch. Authenticated calls carry `X-License-Request-ID`, `X-Installation-ID`, `X-Device-Timestamp`, `X-Device-Credential-ID`, `X-Device-Signature`; header IDs/time must equal the body. See `device-authentication.md`.

Activation returns `success`, correlation/time, installation ID, `device_credential`, `license_document`, `lease`. Heartbeat returns correlation/time, new lease/document. Deactivation returns `status=disabled`, `deactivated=true`. Signed envelopes contain `key_id`, `schema_version`, canonical `payload`, and Base64 Ed25519 signature.

Transfer creation returns ID, state, one-time claim token, expiry. Store the token encrypted; server stores only its hash. Status returns state, expiry, optional failure code and completed signed result. See `status-state-machine.md`.

## Errors, retry, compatibility

```json
{"success":false,"request_id":"uuid","error":{"code":"UPPER_SNAKE_CASE","message":"safe message","fields":{},"retryable":false}}
```

Retry only when `retryable=true`, with backoff+jitter and identical UUID/body. Validation/trust failures are not retryable. `409 CONCURRENT_REQUEST_CONFLICT`, signing/control-plane unavailability are explicit. No response exposes private keys/raw credentials.

No v2 caller parses legacy v1 `data.lease`. v1 stays separately tested. Contract changes require synchronized server/client fixtures and schema tests before implementation.