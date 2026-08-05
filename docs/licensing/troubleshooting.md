# Licensing troubleshooting

| Symptom | Safe diagnosis | Resolution boundary |
|---|---|---|
| readiness 503 | Check component labels only; run DB TLS and key preflight from the container | Do not print paths or key IDs in public health output |
| activation `CAPACITY_EXCEEDED` | Run installation-capacity preflight and inspect authoritative statuses | Disable/revoke/transfer only through audited workflow |
| heartbeat stale checkpoint | Compare request ID, epoch, sequence, and stored idempotency outcome | Retry the exact request; never decrement sequence |
| signature rejected | Confirm key ID exists in client overlap bundle and is active/not revoked | Distribute trust bundle before signing-key cutover |
| client clock error | Compare signed server time with monotonic checkpoint and allowed skew | Correct system time; never widen policy silently |
| transfer remains pending | Check claim-token possession, expiry, reviewer/approver separation, and candidate status | Approve/reject with current-password confirmation |
| backup preflight fails | Check only `mysqldump`/key-reference availability and MySQL TLS | Mount required external components; never export plaintext keys |
| scheduler stale | Inspect queue worker and `license_operation_states` freshness | Restart scheduler, then run missed jobs dry-run first |

When escalating, include error code, UTC time, correlation ID, application version, and redacted state transition. Exclude passwords, tokens, credentials, raw encrypted packages, database connection strings, and machine fingerprints.
