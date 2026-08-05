# Isolated real HTTP contract harness

This Compose stack uses a dedicated project, an ephemeral MySQL `tmpfs`, synthetic credentials, a read-only source mount, and separate server/client processes. It has no published port and does not attach to the runtime Compose project, database, network, or volumes.

Run from the license-server repository root:

```powershell
docker compose -p decor-office-license-contract -f tests/Contracts/Http/docker-compose.yml up --abort-on-container-exit --exit-code-from client-contract
docker compose -p decor-office-license-contract -f tests/Contracts/Http/docker-compose.yml down
```

Phase 1 intentionally verifies the known v1 mismatch over real local HTTP. Once `/api/v2/heartbeat` is implemented, the probe is upgraded to require the signed v2 fixture and the separate Decor Office consumer validator.
