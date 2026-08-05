# Baseline and architecture record

## Git bases

- License server: `feature/license-artifact-recovery-and-hardware-identity` from `0849963fe65332e80f5b333b2ae6b76a479433ff`.
- Decor Office: `feature/hardware-identity-and-license-recovery` from `86493e9bf4696a2702250c1fd6bfceb1d10d9f3b`.
- No `AGENTS.md` file exists in either repository.

## Preserved local files

The server worktree already contained `docker-compose.yml`, `audit-output/`, `change_license_server_port.php`, and `docker-compose.yml.bak.20260804-232958`. They are user-owned and excluded from every stage/commit.

## Baseline verification

- Server offline/transfer/audit target: 30 tests, 183 assertions, passed in 49.25 seconds on a dedicated MySQL 8.4 tmpfs stack.
- Decor Office identity/offline/restore target: 26 tests, 165 assertions, passed in 24.80 seconds on SQLite memory.
- The temporary Compose project was removed with `docker compose down`; no `-v` and no persistent volume was used.

## Chosen design

The detailed compatibility and authority decision is in `docs/licensing/artifact-recovery-and-hardware-identity.md`. The design extends v1 additively, introduces an immutable issuance ledger and deterministic hash-only hardware matcher, and keeps truly different hardware on the existing transfer workflow.

No runtime migration, deployment, push, merge, or persistent-volume mutation was performed.
