# Production deployment

Production uses `compose.production.yml`, not the local `docker-compose.yml`. The local stack remains available at `http://localhost:7777`; production requires a canonical HTTPS URL and binds its unprivileged HTTP proxy to loopback for an external TLS terminator.

## Release inputs

- Build and publish the `production` and `production-web` Docker targets under immutable digests.
- Generate an SBOM with `docker sbom <image@digest>` (or Syft) and scan with `docker scout cves <image@digest>` and the organization registry scanner. Block Critical findings and unresolved exploitable High findings.
- Create external secrets for the Laravel app key, least-privilege database password, MySQL CA, signing/encryption key files, and backup key. Never place their values in environment files or image layers.
- Set only the non-secret values shown in `docker/production.env.example`. `LICENSE_SERVER_URL` must be the public `https://` origin.
- Provision separate MySQL accounts: runtime (`SELECT`, `INSERT`, and required lifecycle `UPDATE`; no schema DDL; no audit `UPDATE/DELETE`), migration (temporary DDL during an approved release), and backup (`SELECT`, `SHOW VIEW`, `TRIGGER`, `EVENT`, with no writes). Require TLS and server-certificate verification.

## Preflight and rollout

1. Verify encrypted backup and off-site copy; record RPO/RTO.
2. Run `php artisan migrate:status` with the migration account. Review all additive migrations and table-lock estimates. Do not run migrations from container startup.
3. Run image signature, SBOM, vulnerability, and Compose configuration checks.
4. Apply migrations in an approved maintenance/change window, then immediately remove migration credentials.
5. Start `app`, then `web`, `queue`, and `scheduler`. Check `/api/health/live`, `/api/health/ready`, queue depth, and the five-minute scheduler heartbeat.
6. Run synthetic v2 activation/heartbeat/deactivation with test authority data; never use a real customer license.
7. Monitor errors, DB saturation, job failures, signing-key retirement warnings, and audit export/backup verification for one lease check interval.

The services run with a read-only root filesystem, all Linux capabilities dropped, no-new-privileges, bounded CPU/memory/PIDs, and writable no-exec tmpfs only. Private storage is not exposed by Nginx. Audit exports and backups in tmpfs must be collected immediately into encrypted off-site storage; for durable local staging, use a separately provisioned encrypted volume with correct non-root ownership.

## Upgrade and rollback

Deploy by immutable digest. Roll back application and proxy digests together. Do not roll database schema backward automatically. Additive schema remains compatible with the previous release; if an application rollback occurs, stop new v2 issuance only if the prior version cannot understand the new state, keep audit/backup workers running, and restore service after validation. Database restoration is a separate incident procedure and is never an application rollback mechanism.

No production deployment, secret creation, migration, backup, or restore is performed by this repository change.
