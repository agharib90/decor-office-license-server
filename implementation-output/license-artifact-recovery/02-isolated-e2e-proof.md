# Isolated cross-repository E2E proof

## Reproduction

Run from the license-server repository:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/run-isolated-license-recovery-e2e.ps1
```

The runner creates a unique MySQL 8.4 container on `tmpfs`, a unique Docker network, temporary signing/encryption test keys, three independent client SQLite databases and installation key stores, and hash-only synthetic hardware evidence. Repository mounts are read-only. It creates no named Docker volume and removes only its unique container, network, and verified temp directory in `finally`.

## Verified scenario

- A received the initial one-year subscription artifact; two downloads had identical bytes and SHA-256.
- B used a new installation ID and device key with matching hardware hashes. Same-device rebind revoked A, preserved the original end date, kept `max_installations=1`, and left exactly one active installation.
- C used different hardware hashes and returned `different_device`, requiring transfer.
- The end date changed only after an explicit renewal, producing revision 2 for B.
- B imported revision 1, replayed it idempotently, upgraded to revision 2, and rejected revision 1 afterward with `LICENSE_REVISION_DOWNGRADE`.
- Server audit continuity was valid across eight events, and the raw-hardware sentinel was absent from stored requests/events.

## Evidence from the successful reusable-runner execution

| Check | Result |
|---|---|
| Server E2E | 1 passed, 33 assertions |
| Client E2E | 1 passed, 13 assertions |
| Redownload bytes | identical |
| Redownload SHA-256 | `8351d766c0725d046c0316282fec6094b97c95a3e37c7d7a8b8ded05480b9726` both times |
| B revision 1 SHA-256 | `fc5ee29151f13b015ec847e1804a253a70c27cca410f448dd92f3e03d6903578` on server and client |
| B revision 2 SHA-256 | `233c80cab73a11fe377e03e37b9f05378afeda468e7f2fc33b3498920327fb2f` on server and client |
| Original expiry equals post-rebind expiry | yes |
| Active installations after rebind | 1 |
| A status | revoked |
| C decision | different_device |
| Current client revision | 2 |
| Downgrade result | `LICENSE_REVISION_DOWNGRADE` |
| Raw hardware present | no |
| Resources after cleanup | 0 matching containers, 0 matching networks, 0 matching temp directories |

The PHPUnit result-cache warning is expected because the repository is deliberately mounted read-only; it does not affect test results and no cache file is committed.