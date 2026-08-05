# Migration and preflight plan

## Safety

No implementation test ran migrations against runtime. Verification used `decor_license_server_testing`, ephemeral contract MySQL, or SQLite memory. Production requires change window, encrypted backup, restore rehearsal, explicit approval.

## Preflight

1. Record versions/image digests/branch commits.
2. Confirm verified MySQL TLS, separate least-privilege app/migration accounts, scheduler locks, UTC/NTP, HTTPS, health, alerts, redaction.
3. Run read-only capacity/schema reports: duplicate IDs, capacity overflow, invalid stable IDs, pending transfers, audit continuity, disk/connections.
4. Create encrypted logical backup, verify manifest/checksum/key reference, copy offsite, import isolated MySQL, reconcile authority counts/audit.
5. Load active+retiring trust material and preflight key paths/IDs without state change.

## Migration and verification

Only approved deployment job runs `php artisan migrate --force` with migration account. Timestamp order adds authority tables, transfer, permissions/bootstrap, audit/operations, then `2026_08_05_160000_restrict_license_installation_deletion.php`. Verify `migrate:status`, FKs/indexes, health, queue/scheduler, synthetic lifecycle, independently approved transfer, old-device rejection, audit chain, private storage denial and post-deploy encrypted backup.

## Rollback

Prefer forward repair. Never destructive rollback after v2 authority writes. Stop new mutations, preserve DB/audit, restore prior compatible images, and keep v2 unavailable until compatibility is confirmed. Restore DB first to a new isolated target; promote only after reconciliation and incident approval.