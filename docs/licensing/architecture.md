# Commercial licensing control-plane architecture

## Scope and compatibility boundary

Commercial online licensing is explicitly versioned under `/api/v2`. The pre-existing `/api/v1` and encrypted offline format version 1 remain available for compatibility; they are not silently reinterpreted as v2. A v2 client consumes only the v2 envelope, device-authentication, lease epoch/sequence, and transfer contracts.

```mermaid
flowchart LR
    C["Decor Office client"] -->|"activate: device public key"| A["Licensing v2 API"]
    A -->|"sealed credential + signed document + lease"| C
    C -->|"HMAC heartbeat / deactivate"| A
    A --> L["Authoritative license and installation rows"]
    A --> K["Versioned signing-key registry"]
    A --> E["Append-only hash-chained audit events"]
    P["Vendor portal"] -->|"separate review and approval"| T["Atomic transfer service"]
    T --> L
    J["Scheduler / queue"] --> O["Expiry, stale-device, audit, backup checks"]
    O --> L
    O --> E
```

## Trust boundaries

- The server is authoritative for entitlement, capacity, transfer state, lease epoch/sequence, and key state.
- Activation proves possession of an X25519 private key by requiring the client to decrypt a one-time sealed device credential.
- Heartbeat/deactivation require an active credential and HMAC over method, path, IDs, timestamp, and SHA-256 body hash.
- Lease/document envelopes are Ed25519 signed and identify the key. Trust bundles overlap active/retiring public keys; private material is never in source.
- Transfer request and approval are separate. Approval needs an authorized portal operator and password confirmation. Old revocation, new issuance, capacity, audit, and terminal state are transactional.
- Audit events are model-immutable, UUID/correlation addressed, snapshot stable identifiers, and hash-chained. Production DB privileges must also deny mutation.

## Authoritative data and consistency

`licenses` owns entitlement/capacity. `license_installations` owns device state and is deletion-restricted. `license_device_credentials` stores a keyed hash plus application-encrypted recovery ciphertext. `commercial_license_leases` persists issuance. `license_idempotency_records` binds request UUID to operation/body hash. `license_transfer_requests` stores reviewed state/result. `license_events` is the audit ledger.

Lifecycle/transfer mutations use row locks, transactions, bounded retries, request-hash idempotency, and explicit conflict errors. Exact replay returns the stored response with `X-Idempotent-Replay: true`; changed content under the same UUID is rejected. The client retains the last valid signed lease, retries with backoff/jitter, and applies fail-closed state precedence.

## Operational topology

Production separates unprivileged Nginx, PHP app, queue, and scheduler. Root filesystems are read-only except explicit runtime mounts; capabilities are dropped and resource limits declared. MySQL is external, TLS-verified, least-privilege, encrypted-backup protected, and restored only to an isolated target after checksum/preflight. `/api/health/live` is liveness; `/api/health/ready` is operational readiness.