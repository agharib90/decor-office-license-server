# Phase 3 - licensing v2 lifecycle API

## Delivered control-plane surface

- `POST /api/v2/activate` provisions an installation, a sealed device credential, a signed license document, and authoritative lease sequence 1.
- `POST /api/v2/heartbeat` authenticates the canonical request with the device HMAC credential, checks the persisted epoch/sequence/lease ID, and returns a newly signed document and monotonic lease.
- `POST /api/v2/deactivate` authenticates the current checkpoint, revokes the credential and lease, disables the installation, and increments its epoch.
- All endpoints return stable envelopes and request IDs. Exact completed request replays return the stored response and `X-Idempotent-Replay: true`.
- Legacy `/api/v1` routes and offline activation behavior remain unchanged.

## Delivered Decor Office integration

- Online activation creates the installation X25519 identity, opens the sealed credential, and installs only verified signed artifacts.
- Authenticated calls sign the method/path/request ID/installation ID/timestamp/body hash with the encrypted-at-rest credential.
- Heartbeats use bounded retry with jitter, retain the current lease on failure, and apply signed suspension/reactivation state.
- Online deactivation neutralizes local authority only after server confirmation.
- The scheduler honors signed `next_check_at`; legacy v1 heartbeat remains selectable.

## Cross-repository proof

The isolated Compose harness uses ephemeral MySQL `tmpfs`, synthetic credentials, no published ports, and no runtime volumes. It proved activation, active heartbeat, suspension and recovery, forged HMAC rejection, stale checkpoint rejection, idempotent replay, outage recovery, and server/local deactivation.

Result: 1 test, 33 assertions, passed. Dedicated containers and network were removed after the run.
