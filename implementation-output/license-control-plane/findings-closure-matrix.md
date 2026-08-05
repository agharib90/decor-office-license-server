# Findings closure matrix

All Critical/High findings are closed by executable controls/tests; none by documentation alone.

| ID | Sev | Closure | Executable evidence / boundary |
|---|---|---|---|
| F001 | Critical | Closed | Explicit v2, synchronized schemas/fixtures, producer/consumer and real HTTP E2E |
| F002 | Critical | Closed | Persisted canonical signed leases accepted by real client |
| F003 | Critical | Closed | Atomic reviewed transfer; old credential/lease revoked and old device rejected; disconnected perpetual boundary explicit |
| F004 | High | Closed | Row locks, identity binding, capacity and sealed key proof |
| F005 | High | Closed | Known bootstrap removed; one-time forced-change flow tested |
| F006 | High | Closed, release-gated | Non-root/read-only/cap-drop/errors-off/TLS production package; deployment is operator gate |
| F007 | High | Closed for v2 | HMAC/timestamp/idempotency/epoch/sequence; v1 remains isolated compatibility |
| F008 | High | Closed | Named permissions, separate reviewer/approver, password confirmation tests |
| F009 | High | Closed | Signing/client overlap, X25519 retiring/revoked test, external private refs |
| F010 | High | Closed | Client activate/heartbeat/deactivate/retry/state persistence tests |
| F011 | Medium | Closed | Local URL/7777 aligned; production URL mandatory |
| F012 | Medium | Closed | Transaction locks/unique claims/exact and conflicting replay tests |
| F013 | Medium | Closed | Encrypted backup/checksum/preflight and real isolated MySQL import/count reconciliation |
| F014 | Medium | Closed | UUID/correlation/snapshots/hash chain/model mutation block; DB grant gate |
| F015 | Medium | Closed | `next_check_at`, exponential jitter retry, single-server/overlap locks |
| F016 | Medium | Closed | Canonical mapping and fail-closed precedence tests |
| F017 | Medium | Closed | Eight jobs with retry/unique/overlap/single-server and readiness |
| F018 | Medium | Closed | Additive FK RESTRICT migration and hard-delete regression test |
| F019 | Low | Closed | Production Nginx denies `/storage`; private disks |
| F020 | Low | Closed/operational | TLS CA verification and runtime dirs; certificate monitoring remains operations |