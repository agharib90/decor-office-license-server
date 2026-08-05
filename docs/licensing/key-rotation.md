# Versioned signing key rotation

The server key registry contains only key metadata and filesystem/KMS-style
references: `key_id`, purpose, algorithm, public path, private reference,
activation/retirement/revocation times, and status. Private material is never
stored in the registry state file or printed by management commands.

Use `php artisan license:keys list` and `license:keys preflight` first. Prepared
key state changes are dry-run by default. `--apply` persists metadata only; it
does not generate, copy, or automatically rotate runtime key material.

Safe rotation sequence:

1. provision the new private/public reference through the secret-management
   process;
2. distribute the new public key ID in the Decor Office trust bundle;
3. keep old and new entries trusted during an explicit overlap window;
4. activate the prepared server key after preflight;
5. confirm new v2 envelopes carry the new `key_id`;
6. set the old client `retire_at` cutoff only after deployed clients have the
   bundle and all old artifacts are beyond their supported window;
7. retire the server metadata; revoke only for an actual compromise.

Decor Office selects a public key by signed `key_id`, rejects unknown/revoked
entries and expired trust windows, and accepts both keys during overlap. A v1
envelope without `key_id` continues to use the legacy single public key. Empty
bundles temporarily preserve the same single-key behavior for migration.

## Offline X25519 encryption rotation

The current offline request-decryption pair stays in `license.offline.encryption.private_key_path` / `public_key_path`. Publish the next public key before switching current. Put the previous pair in `license.offline.encryption.keys` with its derived `key_id`, external secret paths, and status `retiring` for a bounded maximum request lifetime. The cipher selects only the envelope `recipient_key_id`, verifies key ID and pair, and ignores entries with `revoked_at`. After the overlap and artifact reconciliation, mark the old entry revoked, verify old-recipient requests fail with `OFFLINE_KEY_MISMATCH`, then remove its private secret under dual control. Signing and encryption retirement are separate changes and require separate evidence.