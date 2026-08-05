# License artifact recovery and hardware identity

## Compatibility decision

Offline envelope format v1 and API v1 remain unchanged. Hardware evidence is an optional, versioned object inside the decrypted activation payload; old requests without it remain valid. Issued `.dolic` files retain envelope schema version 1 while the signed document adds an optional monotonic `artifact_revision`. Consumers that do not know the field continue to validate the signed document.

## Authority model

- `offline_license_issuances` is the immutable source of issued artifact history. Existing bytes are backfilled as revision 1 without re-encryption or re-signing.
- One issuance is current for an installation. Older revisions remain downloadable and never regain authority.
- A commercial snapshot hash makes reissue idempotent. No changed snapshot means redownload, not another revision.
- Download is private, permissioned, route-model scoped, hash-verified, and audited on every successful response.
- Same-device rebind is a new transaction guarded by its own permission and password confirmation. It locks the license, old installation, activation request, and issuance chain; preserves dates/capacity; disables the old authority; creates the new installation; and issues its first immutable revision.
- A `different_device` decision cannot use rebind and must enter the existing transfer state machine.

## Hardware privacy and matching

Decor Office obtains host values through a provider architecture, removes empty and placeholder values, normalizes locally, and hashes every component with SHA-256 domain separation. Only component hashes, provider/version, schema version, and platform enter artifacts or requests. Container IDs, container machine IDs, networks, filesystem IDs, raw serials, private keys, logs, URLs, and audit context are excluded.

The server matcher uses configurable weights and thresholds. Missing values are unavailable, never conflicts. Strong conflicts can force manual review. Output contains score, possible score, confidence, component names grouped as matched/conflicting/unavailable, and one decision: `same_device`, `manual_review`, or `different_device`.

## Rollout and rollback

Migrations are additive and are not run by this implementation task. Production preflight must verify private storage, signing/encryption keys, backfill counts/hashes, unique revisions, current-row uniqueness, restrictive foreign keys, permissions, and an encrypted restore rehearsal. Application rollback preserves the new tables and artifacts; destructive migration rollback is not permitted after issuance data exists.
