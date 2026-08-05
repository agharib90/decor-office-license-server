# Phase 1 — Shared contract and cross-repository harness

Status: Complete
Date: 2026-08-05

## Delivered

- Identical licensing v2 fixtures and JSON Schemas exist in both repositories under `tests/Contracts`.
- Canonical JSON behavior is tested from one shared vector: recursively sorted object keys, order-preserving arrays, unescaped Unicode/slashes, and preserved zero fractions.
- The shared heartbeat lease is signed with a deterministic synthetic Ed25519 key. No operational key or credential is present.
- The server has a dedicated `signV2Envelope()` path that binds `key_id` into signed content and leaves the existing offline v1 `signDocument()` format unchanged.
- Decor Office accepts optional signed `key_id` in a lease envelope while preserving the exact verification input for keyless offline v1 envelopes.
- The server producer test generates the shared signed lease through the real `LicenseLeaseSigner`.
- The Decor Office consumer test installs that output through the real `LicenseLeaseService`, signature verifier, installation identity, protected storage, and isolated SQLite database.
- The exact client-shaped request is exercised against the real legacy server Form Request/controller and permanently characterizes the HTTP 422, response nesting, legacy signature, and sequence mismatch.
- A byte-for-byte synchronization command verifies all nine shared files.

## Isolated real HTTP harness

`tests/Contracts/Http/docker-compose.yml` creates a dedicated `decor-office-license-contract` project with:

- an ephemeral MySQL `tmpfs` database named `decor_license_contract_testing`;
- synthetic database/application credentials;
- a read-only source mount plus temporary storage/cache mounts;
- separate server and client processes on an internal-only network;
- no published port, runtime volume, runtime database, or external network dependency.

The harness reproduced the expected legacy result over real HTTP: HTTP 422 with `VALIDATION_FAILED` and no consumable top-level or nested lease. Its containers and network were removed after the run.

## Verification

- Targeted server contract, heartbeat, and offline coverage: 36 tests, 225 assertions, passed.
- Targeted Decor Office contract, heartbeat, signed-lease, and signature coverage: 25 tests, 74 assertions, passed.
- Full server suite: 132 tests, 674 assertions, passed.
- Full Decor Office suite: 1006 tests, 5100 assertions, passed.
- Shared contract synchronization: 9 byte-identical files.

The known legacy online mismatch remains isolated to `/api/v1/*`. Phase 2 and Phase 3 implement the authoritative persisted state and `/api/v2/*` repair without changing offline v1.
