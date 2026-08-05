# Licensing audit and scheduled operations

## Audit guarantees

Every newly written `license_events` row receives an immutable UUID, correlation ID, request and actor context when available, stable public license/installation UUID snapshots, before/after state, and a SHA-256 link to the prior event. The application model rejects updates and deletes. Database operators should grant the runtime account `SELECT` and `INSERT` on this table, not `UPDATE` or `DELETE`; the application guard is defense in depth, not a replacement for database privileges.

Legacy audit rows remain readable. The additive migration deliberately leaves new identity and hash fields nullable so production migration does not rewrite or lock the full historical table. A controlled offline backfill may assign UUIDs and rebuild a separately attested legacy chain after backup verification.

Daily NDJSON exports retain event UUIDs and chain hashes. Exports are operational copies; authoritative database records are never removed by retention jobs.

## Scheduled operations

The scheduler dispatches one unique queued job per operation. Every job uses three attempts, exponential backoff, a timeout, `withoutOverlapping`, and `onOneServer`. Results are stored in `license_operation_states`; failures also emit a non-sensitive system audit event.

| Operation | Purpose | Mutation |
|---|---|---|
| expiry reconciliation | Move elapsed active/trial licenses to expired | license status only |
| stale installation report | Count inactive devices | none |
| transfer expiry | Expire abandoned pending transfers | transfer state only |
| offline artifact retention | Remove expired generated files | files only; never authority rows |
| audit export retention | Write immutable NDJSON export | export files only |
| backup verification | Validate latest artifact and checksum | none |
| key preflight | Warn before signing-key retirement | none |
| queue/scheduler health | Prove DB and scheduler execution | health state only |

Run `php artisan license:operations all --dry-run` for a safe preview. Production requires both `php artisan schedule:work` (or cron invoking `schedule:run`) and queue workers with monitoring and restart policy.

## Health endpoints

- `GET /api/health/live` proves the PHP service is responding.
- `GET /api/health/ready` checks the database and availability of an active signing key. Scheduler state is reported as `unknown`, `ready`, or `stale` without exposing key IDs, licenses, devices, paths, or exception messages.

Readiness returns 503 only when a blocking dependency is unavailable. Scheduler freshness is separately alertable so a new deployment can become ready before its first five-minute heartbeat.
