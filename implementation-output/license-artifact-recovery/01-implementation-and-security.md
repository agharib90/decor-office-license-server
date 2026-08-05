# Implementation and security record

## Delivered behavior

- The current `.dolic` artifact can be downloaded repeatedly from immutable private storage. Each successful download is hash-verified, parent-scoped, permissioned, and audited; it creates no license, installation, issuance, expiry, or capacity change.
- A commercial snapshot change creates the next immutable revision under the same license and installation. An unchanged snapshot returns the current artifact. One issuance is current and every older revision remains downloadable.
- A same-device recovery request compares optional hash-only evidence, revokes the old installation with `rebound_same_device`, binds the new installation and device key to the same license, and issues revision 1 for that new authority without changing dates or capacity.
- `manual_review` and `different_device` never auto-rebind. A different device is sent to the existing transfer/replacement workflow.
- Decor Office persists monotonic artifact revisions. Re-importing identical current bytes is idempotent, a newer revision becomes authority, and an older revision fails with `LICENSE_REVISION_DOWNGRADE`.

## Database changes

Server migrations (not run on a runtime database):

1. `2026_08_06_100000_create_offline_license_issuances.php`
   - immutable artifact bytes, SHA-256, payload/snapshot hashes, signing key ID, reason, actor, revision, current status, and historical links;
   - restrictive foreign keys, unique installation/revision, and MySQL generated-column uniqueness for one current issuance;
   - legacy backfill copies the exact stored bytes and hash as revision 1.
2. `2026_08_06_110000_add_same_device_rebind_to_offline_requests.php`
   - rebind status, license/old-installation links, match result, reason, reviewer/time, and idempotency key.

Client migration (not run on a runtime database):

1. `2026_08_06_100000_add_artifact_revision_to_license_documents.php`
   - backfills deterministic revision order, adds an authority/revision unique constraint, and defaults legacy v1 documents to revision 1.

## Transaction and replay controls

- Issuance and rebind use database transactions, `lockForUpdate`, UUID idempotency keys, retryable transaction boundaries, and database uniqueness.
- Replaying the same reissue or rebind key returns the existing result without another artifact, installation, or audit transition.
- A second serialized reissue with a different key but the same snapshot returns the current issuance. This is the state observed by a competing request after the row lock is released.
- Artifact persistence failure rolls back authority changes and deletes only the newly attempted private path.

## Privacy and authorization

- Hardware components are normalized and SHA-256 hashed on the host with component-specific domain separation.
- The accepted evidence contains only schema/provider/version/platform and component hashes or null. Raw values are rejected server-side and excluded from UI, logs, URLs, exceptions, and audit metadata.
- Host identity is stored outside public storage, gitignored, and mounted read-only into Docker. Missing evidence remains backward compatible and cannot silently approve rebind.
- Separate permissions protect artifact download, artifact reissue, rebind review, and rebind approval. Reissue/rebind also require current-password confirmation and an operator reason.
- Route-model parent checks prevent artifact IDOR.

## Compatibility

Offline v1 and API v1 remain valid. `hardware_identity` and `artifact_revision` are additive optional fields. The existing v2 contract fixtures remain byte-identical between repositories.