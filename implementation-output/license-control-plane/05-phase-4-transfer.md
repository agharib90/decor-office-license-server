# Phase 4 - atomic device replacement transfer

## State and authority

`license_transfer_requests` persists the source and destination installations,
restore evidence, idempotency hash, expiry, actors, correlation ID, failure
state, and the deterministic issued result. Status changes are owned by
`LicenseTransferStateMachine`.

The public request endpoint verifies that the known source belongs to the
license, creates the destination as disabled, and returns a random claim token.
The token is verified by hash; its recoverable server copy and the client's
pending record are encrypted at rest. A UUID alone never grants result access.

Approval requires a super-admin and current-password confirmation. One locked
transaction checks expiry and capacity, marks the old installation transferred,
advances authority epochs, revokes its credential and lease, activates the new
installation, issues a sealed credential plus signed document and lease, writes
the correlated audit event, and stores the result. Exact repeat approval returns
that stored result.

## Device replacement client

`license:transfer --restore-id=<uuid>` reads a completed device-replacement
restore journal and submits only public/safe evidence: old and new installation
IDs, prior license hint, backup-origin metadata, journal reference/hash, device
public key, key ID, and fingerprint. It never includes old private keys or
license/lease files. The replacement remains read-only. After portal approval,
`license:transfer --poll` claims and verifies the signed destination artifacts,
then installs them and deletes the encrypted pending claim.

## Offline perpetual limitation

The portal warns and requires explicit operator acknowledgement: an old
perpetual offline file cannot be remotely recalled. Transfer blocks future
renewal/reissue, marks the old installation transferred, and invalidates online
contact, but does not claim immediate revocation of an already exported file.
