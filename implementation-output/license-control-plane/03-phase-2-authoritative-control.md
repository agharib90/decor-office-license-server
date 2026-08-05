# Phase 2 — Authoritative device and lease control

Status: Complete
Date: 2026-08-05

## Persistence delivered

- `licenses.max_installations` is independent from `max_users` and defaults to one.
- Installations persist `lease_epoch`, `last_lease_sequence`, device fingerprint, X25519 public key, and device key ID.
- Device credentials persist an external UUID, one-way integrity hash, lifecycle status/timestamps, device metadata, and encrypted credential material.
- Authoritative leases persist UUID, license/installation foreign keys, epoch, monotonic sequence, request correlation/hash, validity, current/revoked state, and the deterministic signed response envelope.
- The idempotency ledger persists operation/scope, request hash, response status/envelope, and completion state.
- Historical credential, lease, and idempotency foreign keys use restrictive deletion. No production/runtime migration was executed.

## Symmetric credential custody decision

HMAC verification requires the server to recover the symmetric key; a one-way hash alone cannot verify an HMAC. The implementation therefore stores two separate values:

- a keyed SHA-256 credential hash for integrity checking; and
- Laravel-encrypted credential ciphertext for the minimum recoverable verifier needed by HMAC.

Raw credential bytes are generated with `random_bytes(32)`, returned only inside an X25519 sealed box, never serialized to logs/audit/context, and zeroed after cryptographic use. The credential model hides both sensitive columns. This resolves the mathematical conflict in the initial “hash only + symmetric HMAC” preference without storing plaintext.

## Transactional control plane

`CommercialLicenseLifecycleService` centralizes activation, heartbeat, and deactivation state transitions. It composes:

- `DeviceCredentialService` for issuance, sealed delivery, recovery, and revocation;
- `DeviceAuthenticationService` for timestamp/header/body binding and HMAC verification;
- `LicenseIdempotencyService` for exact replay and conflict detection;
- `LeaseIssuanceService` for locked persisted epoch/sequence and canonical v2 signing;
- `CommercialLicenseStatusService` for restrictive state precedence; and
- `CommercialLicenseDocumentService` for client-compatible key-identified documents.

License and installation rows are locked, sequence advances once, re-credentialing advances epoch, signing/encryption errors roll back, and audit/idempotent responses share the transaction.

## Capacity preflight

`php artisan license:preflight-installation-capacity` is read-only. It supports both the pre-migration proposed default and per-license post-migration capacity, exits non-zero on violations, and changes no records.

## Verification

- Phase 2 targeted suite: 9 tests, 34 assertions, passed.
- Full server suite: 141 tests, 710 assertions, passed.
- Tests explicitly forced `APP_ENV=testing` and `DB_DATABASE=decor_license_server_testing`.
- Offline v1 and all legacy v1 tests remain green.
