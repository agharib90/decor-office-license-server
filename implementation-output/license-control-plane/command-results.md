# Command Results

This file records executed verification commands without secrets.

## Phase 0 — baseline

| Command | Exit | Tests / assertions | Duration | Result |
|---|---:|---:|---:|---|
| Server targeted PHPUnit: activation, heartbeat, deactivation, signing and offline classes | 0 | 49 / 334 | 11.132 s | PASS |
| Client targeted PHPUnit: Licensing plus restore/import classes | 0 | 200 / 906 | 55.571 s | PASS |
| Server full PHPUnit suite | 0 | 125 / 648 | 17.505 s | PASS |
| Client full PHPUnit suite | 0 | 1,000 / 5,075 | 154.373 s | PASS |

Isolation evidence:

- Server `phpunit.xml` and `tests/bootstrap.php` force MySQL database `decor_license_server_testing`, array cache/session, sync queue, and testing environment.
- Decor Office `phpunit.xml` forces SQLite `:memory:`, array cache/session/mail, sync queue, and disabled enforcement by default.
- Result caching was disabled for all four runs.

No failures occurred.

## Phase 1 — contract mismatch reproduction

- Command: `docker compose exec -T app php artisan test --do-not-cache-result tests/Feature/Contracts/LegacyHeartbeatContractMismatchTest.php`
- Initial expectation: the exact client-shaped heartbeat request would receive HTTP 200 and a top-level `lease` from legacy `/api/v1/heartbeat`.
- Observed result: expected failure; HTTP 422 was returned instead of 200 (1 test, 1 assertion, 5.27 seconds).
- Cause captured by the permanent characterization test: legacy v1 requires an embedded legacy signed lease and returns `data.lease`; the client-shaped/v2 request supplies lease IDs and sequence metadata and consumes top-level `lease`.

### Phase 1 verification

- Producer/consumer targeted server run: 36 tests, 225 assertions, passed.
- Decor Office real-validator targeted run: 25 tests, 74 assertions, passed.
- Shared fixture synchronization: 9 files byte-identical.
- Isolated real HTTP Compose harness: passed; legacy request returned expected HTTP 422 with no lease. The first harness attempt exposed an `artisan serve` environment reload issue; adding `--no-reload` kept the worker on the ephemeral MySQL configuration, after which the harness passed. Both attempts cleaned the dedicated containers and network.
- Full server suite: 132 tests, 674 assertions, passed.
- Full Decor Office suite: 1006 tests, 5100 assertions, passed.
- Result caching was disabled for PHPUnit runs.

## Phase 2 — authoritative device and lease control

- Targeted lifecycle command explicitly forced `APP_ENV=testing`, `DB_DATABASE=decor_license_server_testing`, array cache/session, and sync queue.
- Targeted result: 9 tests, 34 assertions, passed.
- Full server result under the same explicit isolation: 141 tests, 710 assertions, passed in 17.99 seconds.
- The new migration was exercised only through `RefreshDatabase` against `decor_license_server_testing`; no runtime/production migration command was run.
- Capacity preflight was exercised as a read-only failing report and preserved both installation rows.

## Phase 3 - licensing v2 lifecycle API and client integration

- Server targeted v2 API result: 2 tests, 46 assertions, passed.
- Client targeted v2 plus compatibility result: 27 tests, 95 assertions, passed.
- Isolated real HTTP cross-repository lifecycle: 1 test, 33 assertions, passed in 49.64 seconds. The dedicated containers and network were removed after the run.
- Full server suite with explicit testing environment and database: 143 tests, 756 assertions, passed in 22.96 seconds.
- Full Decor Office suite on SQLite `:memory:`: 1010 tests, 5132 assertions, passed in 181.66 seconds; the real-network contract test was skipped as designed outside its isolated Compose harness.
- No runtime database migration was executed.

## Phase 4 - atomic device replacement transfer

- Server targeted transfer workflow: 5 tests, 26 assertions, passed.
- Decor Office transfer plus replacement-neutralizer/restore target: 8 tests, 62 assertions, passed.
- Full server suite on explicit testing database: 148 tests, 782 assertions, passed.
- Full Decor Office suite on SQLite `:memory:`: 1012 tests, 5143 assertions, passed; 1 real-network test skipped outside its isolated harness.
- Transfer issuance failure rollback, duplicate request/approval, portal separation, and perpetual-offline acknowledgement were exercised.
- Runtime migrations executed: NO.

## Phase 5 - authorization, state, and bootstrap governance

- Server targeted permission/status/authentication/transfer gate: 18 tests, 78 assertions, passed.
- Decor Office bootstrap/forced-change target: 22 tests, 113 assertions, passed.
- Full server suite on explicit testing database: 152 tests, 804 assertions, passed in 30.39 seconds.
- Full Decor Office suite on SQLite `:memory:`: 1012 tests, 5143 assertions, passed; 1 isolated-network test skipped.
- Source scan found no application reference to the removed known bootstrap password.
- Runtime migrations executed: NO.

## Phase 6 - versioned licensing key trust

- Server targeted signing registry/v2 compatibility: 8 tests, 75 assertions, passed.
- Decor Office trust bundle/signature/lifecycle target: 29 tests, 91 assertions, passed.
- Full server suite on explicit testing database: 154 tests, 810 assertions, passed in 24.98 seconds.
- Full Decor Office suite on SQLite `:memory:`: 1015 tests, 5149 assertions, passed; 1 isolated-network test skipped.
- No runtime key was generated, activated, retired, revoked, or replaced.
- Runtime migrations executed: NO.


## Phase 7 - audit, scheduled operations, and recovery foundation

- Targeted audit/operations/backup result: 5 tests, 20 assertions, passed.
- Scheduler inspection registered all 8 unique operational jobs with single-server and overlap locks.
- Backup preflight was read-only and correctly reported unavailable `mysqldump` and recovery key in the development container; no artifact was attempted.
- Full server suite on explicit isolated testing database: 159 tests, 830 assertions, passed in 20.13 seconds.
- PHP lint passed for all application, migration, route, and test files.
- Runtime migrations executed: NO. Real backup/restore executed: NO.

## Phase 8 - production packaging and hardening

- Production packaging target: 2 tests, 14 assertions, passed.
- `compose.production.yml` configuration validation: exit 0.
- Production application and unprivileged web image builds: exit 0 for both targets in 189.1 seconds total.
- Image inspection: application UID 33, web UID 101, `mysqldump` available, PHP display errors disabled, Nginx configuration valid.
- Full server suite on explicit isolated testing database: 161 tests, 844 assertions, passed in 22.93 seconds.
- Production deployment executed: NO. Runtime/Pilot volumes touched: NO.
## Final closure and acceptance gates

- Offline encryption overlap plus authority-retention target: 7 tests, 32 assertions, passed.
- Shared contract synchronization: 9 files byte-identical.
- Server contract schema target: 5 tests, 22 assertions, passed.
- Decor Office contract schema target: 5 tests, 22 assertions, passed.
- Final full server suite on explicit `decor_license_server_testing`: **163 tests, 849 assertions, passed in 32.04 seconds**.
- Final full Decor Office suite on SQLite `:memory:`: **1015 passed, 5149 assertions, 2 isolated-network tests skipped, in 101.94 seconds**.
- Final isolated real HTTP/transfer run: **2 tests, 48 assertions, passed in 48.99 seconds**; total Compose wall time 119.2 seconds.
- Fresh MySQL migration included `2026_08_05_160000_restrict_license_installation_deletion.php` and passed.
- Encrypted backup was decrypted/imported into the second tmpfs MySQL; authority counts, completed transfer, audit UUID/hash continuity verified.
- Dedicated E2E containers/network were removed with `docker compose down` and no `-v`.
- Runtime migrations/deployment/volumes touched: **NO**.