# Cross-repository E2E report

The dedicated harness used source and restore MySQL 8.4 instances backed only by tmpfs, source-mounted server, and real Decor Office client. It did not attach/delete runtime volumes.

- Real lifecycle plus replacement: **2 tests, 48 assertions, PASS**.
- Activation delivered sealed credential and signed document/lease accepted by real client.
- Authenticated heartbeat renewed persisted lease.
- Restore journal requested A→B; separate operator approved.
- Old A rejected; new B installed result and heartbeated.
- Errors, correlation, idempotency, key trust and binding crossed real HTTP.

Then the harness created a real encrypted backup, verified manifest/checksum/read-only preflight, decrypted/imported into second isolated MySQL, reconciled `licenses`, `license_installations`, `license_events`, `license_transfer_requests`, and verified audit UUID/hash continuity/completed transfer. Probe: `Encrypted backup restored into isolated MySQL with authority and audit continuity verified.`

Final rerun after the deletion-restriction migration: 119.2s total; test phase 48.99s. The earlier accepted full run was 256.5s total / 85.18s test phase. Dedicated containers/network were removed with `docker compose down`; no `-v`; DB storage was tmpfs.