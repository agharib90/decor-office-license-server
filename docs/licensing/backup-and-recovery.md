# Backup and recovery

## Policy and envelope

The supported authority backup is a consistent MySQL dump created with `--single-transaction`, `--quick`, and without table locks. It is gzip-compressed, then encrypted with Sodium Secretbox. The 32-byte backup key is referenced by `LICENSE_BACKUP_ENCRYPTION_KEY_REFERENCE`; it is never stored in the repository, artifact, manifest, image, log, or database.

Each artifact has a JSON manifest containing the SHA-256 checksum, application version, migration names, signing-key IDs and lifecycle states (never private key material or paths), creation time, encryption format, RPO/RTO, and off-site-copy requirement.

Default objectives are RPO 24 hours and RTO 4 hours. Keep at least 35 days locally and replicate encrypted artifacts plus manifests to access-controlled, versioned off-site storage. Test recovery at least quarterly and after schema or key-management changes.

## Commands

All commands are safe by default:

```text
php artisan license:backup preflight
php artisan license:backup create
php artisan license:backup create --execute
php artisan license:backup verify
php artisan license:backup restore-preflight private/backups/<manifest>.manifest.json
```

`create` without `--execute` performs no backup. `restore-preflight` verifies checksum, decrypts in memory, validates the dump signature, and never connects to a restore target. There is intentionally no production restore command.

## Isolated restore procedure

1. Open an incident/change record and identify an encrypted artifact whose manifest and off-site copy agree.
2. Provision an isolated MySQL instance with no route to production and credentials distinct from production.
3. Run restore preflight using a separately mounted recovery key.
4. Decrypt only inside the isolated recovery host; import using a restricted one-time account.
5. Run migrations in report-only status first, then application integrity, audit-chain, row-count, signing-key-reference, and lifecycle acceptance checks.
6. Record achieved RPO/RTO and destroy plaintext dump, temporary credentials, and the isolated environment under the recovery policy.
7. Promotion or production restoration requires explicit operator approval and a separate, peer-reviewed runbook. Application runtime never performs it.

The production image includes the MySQL client only for controlled backup jobs. Secrets must be injected by the orchestrator as read-only files.
