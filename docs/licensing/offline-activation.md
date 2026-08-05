# Offline activation

Offline format v1 is preserved as an explicit compatibility workflow, separate from commercial `/api/v2`.

Client request contains UUID request/installation, fingerprint, deployment mode, X25519 device key and time. It is sealed to server X25519 key and wrapped with format/version/algorithm/recipient key ID/ciphertext. Server validates/imports idempotently, applies entitlement/capacity, and issues signed payload sealed only to requesting device.

## Encryption-key rotation

Current key paths are `license.offline.encryption.private_key_path` and `public_key_path`. During bounded rotation, previous entries may be listed in `license.offline.encryption.keys` with exact `key_id`, public/private paths, and status `active` or `retiring`. Decryption uses only the entry named by `recipient_key_id`. Entries with `revoked_at` or other status are ignored. Key ID fingerprint and pair match are verified.

Publish new public key before current switch; retain previous private key only for maximum request lifetime; validate both; mark old revoked; remove secret after retention gate. Private values never enter env vars, logs, DB or source.

Malformed/tampered/wrong-key/version/duplicate-conflict/mismatched-device files are rejected. Issuance is audited and installation-bound. A permanently disconnected perpetual artifact cannot be recalled immediately; use bounded validity where recall SLA matters and identity-verified replacement.