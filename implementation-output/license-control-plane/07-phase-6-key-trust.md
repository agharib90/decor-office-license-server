# Phase 6 - versioned key trust

- `SigningKeyRegistry` selects the newest eligible active Ed25519 signing key
  from configuration plus a metadata-only state overlay.
- v2 documents and leases already carry the selected `key_id`; private material
  remains an external reference.
- `license:keys list|preflight|activate|retire` is dry-run unless `--apply` is
  supplied. It never generates or rotates real keys automatically.
- Decor Office `LicenseTrustStore` supports active/overlap/retire/revoke windows
  keyed by `key_id`, while preserving keyless v1 compatibility.
- Tests prove overlap acceptance, current-key issuance, retired/revoked/unknown
  rejection, missing private-key failure, and v1 single-key compatibility.
