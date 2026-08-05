# Isolated real HTTP contract harness

This Compose stack uses a dedicated project, an ephemeral MySQL `tmpfs`, synthetic credentials, a read-only source mount, and separate server/client processes. It has no published port and does not attach to the runtime Compose project, database, network, or volumes.

Run from the license-server repository root:

```powershell
docker compose -p decor-office-license-e2e-server -f tests/Contracts/Http/docker-compose.yml up --abort-on-container-exit --exit-code-from client-contract
docker compose -p decor-office-license-e2e-server -f tests/Contracts/Http/docker-compose.yml down
```

The current harness runs the real Decor Office Laravel test process against the real license-server Laravel HTTP process. It provisions a deterministic synthetic Ed25519 key and license, then verifies activation, authenticated heartbeats, suspension/reactivation, forged and stale request rejection, idempotent replay, outage recovery, and deactivation. A second real-client test performs Device A activation, Device B restore neutralization, HTTP transfer request, isolated operator approval, result polling/install, old-device rejection, and new-device heartbeat. The client source is mounted read-only; only its `storage` and `bootstrap/cache` paths are temporary.

The original Phase 1 `client-probe.php` remains as the permanent legacy v1 mismatch characterization, but it is no longer the Compose entry point.
