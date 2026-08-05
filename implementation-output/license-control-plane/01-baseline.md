# Licensing Control Plane Implementation Baseline

Date: 2026-08-05 (Africa/Cairo)

## Repositories

- License Server: `feature/commercial-license-control-plane` created from `fb578583ce7067d25f94e28e193b2837b6e698a4`.
- Decor Office: `feature/license-control-plane-integration` created from `86493e9bf4696a2702250c1fd6bfceb1d10d9f3b`.
- No `AGENTS.md` exists in either repository.

## Preserved pre-existing License Server worktree state

- `docker-compose.yml` was already modified.
- `change_license_server_port.php` was already untracked.
- `docker-compose.yml.bak.20260804-232958` was already untracked and must never be committed.
- `audit-output/` contains the requested discovery reports and is not part of implementation commits.

Decor Office was clean before the implementation branch was created.

## Runtime and safety

- Local server URL: `http://localhost:7777`; effective container `APP_URL` still reports the known mismatch `http://localhost:7070`.
- Runtime migrations were not executed.
- Runtime/Pilot containers or volumes were not stopped, recreated, or changed.
- Runtime secrets and key material were not read into implementation output.
- Server tests use the distinct `decor_license_server_testing` MySQL schema through forced PHPUnit/bootstrap settings.
- Decor Office tests use SQLite `:memory:`.

## Baseline test gate

| Repository | Scope | Result | Duration |
|---|---|---|---|
| License Server | Targeted API/crypto | 49 tests, 334 assertions, pass | 11.132 s |
| License Server | Full | 125 tests, 648 assertions, pass | 17.505 s |
| Decor Office | Targeted licensing/restore | 200 tests, 906 assertions, pass | 55.571 s |
| Decor Office | Full | 1,000 tests, 5,075 assertions, pass | 154.373 s |

Commands used `--do-not-cache-result`. No outbound real licensing request was sent.

## Confirmed implementation starting point

- Offline v1 activation is compatible and must remain supported.
- Online v1 activation/heartbeat/deactivation remain legacy and are not changed in place.
- The new control plane will use explicit `/api/v2/*` routes, canonical signed documents/leases, device authentication, persisted sequence/epoch, idempotency, installation capacity, and transactionally audited state transitions.
- Production/runtime migrations will not be run during this task.
