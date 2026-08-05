# Device authentication

During v2 activation the client sends a 32-byte X25519 public key and key ID. The server generates 32 random credential bytes, stores a keyed hash and application-encrypted recovery copy, and seals the credential payload to the device key with `X25519-SealedBox`. Only the matching private key can recover it. Re-activation, deactivation, revocation, or transfer revokes prior active credentials.

## Authenticated headers and canonical input

Heartbeat/deactivate require `X-License-Request-ID`, `X-Installation-ID`, `X-Device-Timestamp`, `X-Device-Credential-ID`, and `X-Device-Signature`. First three must exactly equal body values. The HMAC input is six LF-separated lines, no trailing LF:

```text
UPPERCASE_HTTP_METHOD
/api/v2/path
request_id
installation_id
client_time
sha256(raw_request_body)
```

Compute binary HMAC-SHA256 with the unsealed 32-byte credential, then Base64 it. JSON bytes must not change after signing; server comparisons are constant-time.

Timestamp must be within `LICENSE_V2_DEVICE_TIMESTAMP_SKEW_SECONDS` (default 300) of UTC. Credential must belong to installation and be active/unrevoked/unexpired. Request UUID is atomically bound to operation/body hash. Exact replay returns stored response; changed replay is rejected. Lease ID/epoch/sequence must match authoritative checkpoint.

Client credential/private key are encrypted at rest. Server private keys are external secret references. Logs/audit capture IDs, outcomes and hashes—not credential material, private keys or claim tokens.