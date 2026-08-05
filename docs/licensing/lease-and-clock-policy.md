# Lease, retry, and clock policy

Each activation/heartbeat persists and returns an Ed25519-signed lease with UUID, bindings, monotonic sequence, revocation epoch, status, issue/validity times, and `next_check_at`. Only the current persisted lease is renewable. Deactivation/transfer revokes it and advances epoch.

Default v2 lease is 14 days (`LICENSE_V2_LEASE_DAYS`), never past license expiry. Next check defaults to 24 hours (`LICENSE_V2_NEXT_CHECK_HOURS`), never past `valid_until`.

Client validates schema, key ID, signature, bindings, monotonic epoch/sequence and time before atomic replacement. It schedules `next_check_at`, retries transient failures with exponential backoff+jitter, and uses single-server/overlap locks. Retry reuses exact UUID/serialized body.

Authenticated calls tolerate default 300 seconds absolute skew. `DEVICE_CLOCK_SKEW` requires clock repair, never weakened validation. Client records trusted server time and detects material backward movement. Unsigned local time cannot extend a lease.

Denial precedence: revoked/transferred/disabled installation; revoked/suspended/expired license; invalid signature/binding; lease expired beyond implemented grace; feature/seat denial. Unreachable server does not erase a still-valid lease; after validity/grace commercial actions fail closed while recovery/admin stays available.

A perpetual fully offline artifact cannot receive immediate remote revocation. Transfer records the offline-expiry-pending path and uses artifact expiry/operator recovery policy; this is not an online v2 bypass.