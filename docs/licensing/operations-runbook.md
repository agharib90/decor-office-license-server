# License control-plane operations runbook

## Daily checks

Confirm liveness/readiness, queue depth, scheduler heartbeat freshness, failed jobs, backup verification, audit-export completion, off-site replication, database TLS, disk/object-store capacity, and signing-key retirement horizon. Alert on readiness 503, three job attempts exhausted, scheduler state stale beyond 20 minutes, invalid/missing backup past the 24-hour RPO, or a signing key inside its warning window.

Use correlation IDs to trace portal/API requests through structured logs and `license_events`. Never paste credentials, ciphertext, private keys, raw request bodies, or license/device identifiers into alerts.

## Safe commands

```text
php artisan license:operations all --dry-run
php artisan license:backup preflight
php artisan license:backup verify
php artisan license:keys list
php artisan license:keys preflight
php artisan migrate:status
php artisan schedule:list
php artisan queue:monitor default:100
```

Commands that mutate authority (`license:operations` without `--dry-run`, key actions with `--apply`, backup `create --execute`, and migrations) require an approved change or incident record. There is no runtime restore command.

## Incident priorities

- Signing unavailable: preserve the last valid client lease, stop new issuance, verify externally mounted key references and registry lifecycle, and do not generate/activate a replacement without the key ceremony.
- Database unavailable: keep readiness failed, halt workers that retry writes, restore connectivity/TLS, then reconcile idempotency and lease sequences.
- Scheduler stale: keep API service available if DB/signing are healthy, restart only the scheduler service, verify the health operation record, then run missed operations in dry-run first.
- Suspected key compromise: revoke the key metadata through an approved ceremony, distribute an updated client trust bundle before cutover when possible, preserve audit evidence, and assess offline clients that cannot receive immediate recall.
- Backup verification failure: freeze retention deletion, locate the last verified off-site artifact, run isolated restore preflight, and create a new backup only after the cause is understood.

Offline perpetual files cannot be recalled immediately. Transfer approval explicitly requires acknowledging that limitation. Subscription/trial clients and offline subscriptions that later lease are controlled at their next authenticated contact or signed-lease boundary.
