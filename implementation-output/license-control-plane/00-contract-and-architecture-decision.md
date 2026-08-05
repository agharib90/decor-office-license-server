# Licensing v2 Contract and Architecture Decision

Status: Accepted for implementation
Date: 2026-08-05
Scope: Decor Office License Server and Decor Office client

## Decision summary

Create an explicit `/api/v2` commercial control plane while preserving the existing offline v1 format and legacy `/api/v1` online routes. V2 uses the canonical JSON and Ed25519 verification already implemented by Decor Office, standard Base64 signatures, per-installation HMAC credentials, persisted monotonic lease sequence/epoch, request idempotency, installation capacity, and transactionally correlated audit events.

## 1. Version and compatibility

- Offline activation v1 remains byte/schema compatible.
- `/api/v1/activate`, `/api/v1/heartbeat`, and `/api/v1/deactivate` remain legacy/deprecated; their ambiguous lease format is not extended.
- New endpoints are `/api/v2/activate`, `/api/v2/heartbeat`, and `/api/v2/deactivate`.
- V2 response documents and leases reuse the client's signed envelope schema version 1. API schema version and signed-envelope schema version are intentionally separate.

## 2. Canonical JSON and signatures

- Signed content is `{schema_version, payload}`.
- Objects are recursively sorted by string key; arrays preserve order.
- JSON flags match the client: unescaped slashes/unicode and preserved zero fractions.
- Ed25519 signs the canonical UTF-8 JSON bytes.
- Signature encoding is standard Base64, never legacy Base64URL.
- V2 signed envelopes include `key_id` outside the signed payload and inside signed content where required by trust policy; the final fixture will make this unambiguous and validators will cover it.

## 3. Device authentication

- Online activation uses the device's existing X25519 public encryption key only to deliver a newly generated random credential confidentially; X25519 is not used as a signing key.
- The server generates 32 random bytes and returns them only in a sealed-box activation package encrypted to the device public key.
- Decor Office decrypts the package and stores the credential in protected private storage.
- The server stores `credential_id` plus an HMAC/SHA-256 one-way credential hash, never the raw credential.
- Authenticated requests include `X-License-Request-ID`, `X-Installation-ID`, `X-Device-Timestamp`, `X-Device-Credential-ID`, and `X-Device-Signature`.
- Signature input is a newline-delimited canonical string: uppercase method, normalized path, request UUID, installation UUID, UTC timestamp, lowercase SHA-256 hex of the exact request body.
- `X-Device-Signature = base64(HMAC-SHA256(canonical_request, raw_device_credential))`.
- Server time is authoritative; allowed skew defaults to 300 seconds. Replayed request IDs are handled by the idempotency ledger.

## 4. Idempotency

- Every mutating V2 request requires a UUID request ID in both body and header; they must match.
- The server stores request ID, normalized request hash, operation, installation/license scope, response status and deterministic response envelope/reference.
- Exact request replay returns the stored response without incrementing lease sequence or repeating state changes.
- Reused request ID with a different request hash returns HTTP 409 `IDEMPOTENCY_CONFLICT`.
- Idempotency and lifecycle writes share the same transaction.

## 5. Lease sequence and epoch

- Each installation has one authoritative `lease_epoch` and `last_lease_sequence`.
- Normal renewal increments sequence exactly once under an installation row lock.
- First lease is sequence 1, epoch 1.
- Credential rotation, transfer, and authority reset increment epoch and restart sequence at 1.
- Heartbeat supplies current lease ID, sequence and epoch. A stale sequence/epoch returns stable non-retryable domain errors unless the request is an exact idempotent replay.
- Lease records are retained; only one current unrevoked lease exists logically per installation/epoch.

## 6. Signed lease response

Top-level V2 response contains `success`, `request_id`, authoritative `server_time`, `lease`, and optional `license_document`. The signed lease payload contains:

- `lease_id`, `license_id`, `installation_id`
- `sequence`, `epoch`, `status`
- `issued_at`, `valid_from`, `valid_until`, `next_check_at`

The maximum lease duration remains 14 days by default and is bounded by license/grace dates. Client time never defines validity.

## 7. Activation response

Activation validates customer/product/license dates/status and installation capacity while locking the license. It creates/binds the installation, credential record, canonical signed license document, and initial lease when required. The returned activation package containing the raw credential is X25519 sealed to the supplied device public key. Logs/audit store IDs/hashes only.

## 8. Status precedence

Highest-precedence restrictive state wins:

1. Customer suspended/inactive.
2. License revoked, suspended, expired/not-started/date-expired.
3. Installation transferred, revoked, disabled.
4. Credential revoked/expired.
5. Lease signed status and time window.
6. License active/trial/grace/read_only entitlement state.

The normalized signed lease status vocabulary is `active`, `suspended`, or `revoked`; local grace/read-only is derived by Decor Office from the signed status, dates, outage policy, and protected clock. Server license state uses the unified vocabulary `trial`, `active`, `grace`, `read_only`, `suspended`, `revoked`, `expired`.

## 9. Installation capacity

- `licenses.max_installations` is distinct from `max_users` and defaults to 1 for new licenses.
- A read-only preflight command reports existing licenses exceeding the proposed capacity before any runtime migration.
- Activation counts active/eligible installations under a locked license row.
- Disabled installations do not consume capacity; revoked/transferred installations never reactivate without an explicit governed transition.

## 10. Transfer semantics

- Transfer is an explicit state machine with old/new installation links, evidence, reason, expiry, idempotency key, approver and audit correlation.
- Approval locks transfer, license and both installations, revokes old credentials/leases, marks old installation transferred, advances authority, binds the new device, and stores a deterministic result atomically.
- Repeated approval returns the same result. Conflicting/concurrent approval cannot issue twice.
- Subscription/trial old-device authority ends at next contact and is bounded by the last signed lease/grace.
- Perpetual offline files cannot be remotely recalled; the portal must require an explicit warning acknowledgement and must not claim immediate revocation.

## 11. Request/error schemas

- Shared JSON Schema fixtures live in both repositories under `tests/Contracts/Fixtures/licensing-v2/` and are checked byte-for-byte or by a synchronization test.
- Heartbeat request contains schema version, request/installation/license IDs, current lease ID/sequence/epoch, client UTC time, application version, and sanitized machine name.
- Errors always contain `success:false`, `request_id`, and `{code,message,fields}`.
- Authentication/clock/replay/stale/capacity/transferred/suspended/revoked/expired conditions have stable codes and documented retryability.

## 12. Failure recovery

- State transitions and audit records are committed atomically.
- Signing/encryption failure rolls back lifecycle changes.
- Stored idempotent response allows safe retry after connection loss.
- Client installs a renewed license document first, then its lease. Failure never replaces a valid current artifact.
- Retryable network/5xx errors keep the existing local lease until normal local policy expires; bounded exponential backoff with jitter respects `next_check_at`.
- Migrations are created and tested only in the isolated test database during implementation; runtime migration remains a deployment gate.

## 13. Key rotation foundation

- A key registry references secure files/KMS material and stores public metadata, purpose, algorithm, key ID and lifecycle dates/status.
- Private key bytes are not stored in the database or reports.
- V2 envelopes identify the signing key; Decor Office uses a trust bundle keyed by `key_id` and preserves legacy v1 public-key compatibility.
- Commands are dry-run by default and no real runtime key is rotated in this task.

## 14. Production and operations boundary

Production packaging, TLS, backup/recovery, scheduler health, audit retention/export and key custody are implemented as configuration/services/commands with executable verification, but no production deployment, runtime migration, real restore, real credential change, or key rotation is executed during this task.
