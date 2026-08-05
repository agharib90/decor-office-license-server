# Final license artifact recovery handoff

## Repository state

- License Server branch: `feature/license-artifact-recovery-and-hardware-identity`
- License Server implementation/test head before this documentation commit: `4707100cdbd8940e78b4736be51e16fd0a4a7d74`
- Decor Office branch: `feature/hardware-identity-and-license-recovery`
- Decor Office implementation/test head before documentation: `0c18188ac498b38563f752720841ad27a0a3fee4`
- Local development URL remains `http://localhost:7777`.

Server commits:

- `02998e7` docs: define license artifact recovery architecture
- `e38934c` feat: validate and match hardware identity evidence
- `91d7a13` feat: add immutable license artifact recovery
- `4707100` test: add isolated license recovery verification

Client commits:

- `8a2f618` feat: add privacy-safe host hardware identity
- `04be3c6` feat: enforce offline license artifact revisions
- `0c18188` test: verify cross-repository artifact recovery

## Changed-file groups

Server: artifact/recovery controllers and request validation; license, installation, request, issuance, and user models; evidence matcher, issuance, issuer, cipher, and rebind services; license config; two migrations; RTL license/request views; routes; shared recovery contracts; unit/feature/migration/E2E tests; isolated E2E runner; architecture and implementation reports.

Client: hardware identity command/provider/hasher/artifact services; activation request/import/authority services and controller; license document model and exception; application provider/config; one migration; recovery UI/event presentation; read-only host mount and gitignored host identity directory; shared v1/v2 contracts; unit/feature/migration/E2E tests; client recovery documentation.

## Verification evidence

| Gate | Result |
|---|---|
| Server baseline target | 30 passed, 183 assertions |
| Client baseline target | 26 passed, 165 assertions |
| Server hardware target | 11 passed, 88 assertions |
| Client hardware target | 15 passed, 82 assertions |
| Client DOLIC revision target | 11 passed, 61 assertions |
| Server issuance/rebind final target | 15 passed, 124 assertions |
| Server full suite, MySQL 8.4 tmpfs | 173 passed, 927 assertions, 75.21 s |
| Client full suite, SQLite memory | 1009 passed, 5120 assertions, 476.40 s |
| Server upgrade/backfill migration | passed on MySQL 8.4 |
| Client fresh migration | passed on MySQL 8.4 |
| Client upgrade/backfill migration | 1 passed, 2 assertions on MySQL 8.4 |
| Cross-repository E2E | server 1/33 and client 1/13 passed |
| Shared contracts | 11 files byte-identical |
| PHP formatting/lint | passed |
| Client Compose static validation | passed |

The final server full suite includes the replay assertions for reissue and same-device rebind.

## Safe deployment and migration plan (not executed)

1. Freeze license issuance, artifact import, rebind, and transfer actions for a maintenance window.
2. Take and verify backups using the established backup process; complete an isolated restore rehearsal. Separately verify current signing/encryption key references and private artifact storage permissions without copying private material into Git.
3. Rehearse both migrations against a sanitized database clone. Record legacy issuance counts, file SHA-256 values, duplicate installation/revision candidates, and expected current rows.
4. Deploy the License Server application first, but do not enable traffic. Run its two migrations under controlled change approval.
5. Verify backfill row counts and exact hashes, one-current uniqueness, restrictive foreign keys, permissions, health checks, and a synthetic redownload/reissue/rebind smoke test.
6. Deploy the matching Decor Office package, generate the host identity artifact on each host, and mount it read-only. Run the client migration under the product's normal controlled upgrade process.
7. Verify v1 activation compatibility, revision import ordering, audit events, queue/scheduler health, and error rates before reopening operations.
8. Keep enhanced monitoring through at least one issuance, redownload, reissue, same-device recovery, and different-device transfer review.

Recommended merge/release order: License Server branch first, then Decor Office branch. The database order is server migrations first, then each client migration when its matching client build is installed.

## Rollback plan

- Before migrations: roll back application artifacts normally.
- After migrations but before traffic: use the verified backup and rehearsed rollback only under maintenance approval.
- After any new issuance, rebind, or client revision import: do not run destructive down migrations. Freeze authority-changing operations and forward-fix. Rolling old server code back would bypass the issuance ledger; rolling old client code back could collide with the new revision uniqueness default.
- Never delete the issuance ledger or historical artifact bytes to make an older build start.

## Remaining risks and operational limits

- An already exported perpetual/offline file cannot be remotely recalled. Server-side rebind prevents future renewal/reissue and online authority, but cannot erase bytes held offline. Operators must not promise immediate offline revocation.
- Automatic same-device approval requires sufficient optional host evidence. Missing/weak/strongly conflicting evidence remains manual review or transfer by design.
- Production backfill time depends on real legacy volume and storage readability; only synthetic/fixture data was migrated here. A staging-clone rehearsal and count/hash reconciliation are release gates.
- The matcher thresholds are configurable business/security policy. Changes require reviewed fixtures and a new E2E run.
- Private artifact storage, runtime keys, backups, queues, and scheduler availability are operational dependencies and were not changed in this task.

## Explicit non-actions

- Runtime migrations executed: **NO**
- Deployment executed: **NO**
- Merge executed: **NO**
- Push executed: **NO**
- Production/Pilot/current Docker volumes touched: **NO**
- `.env`, runtime identity, private key, backup, `audit-output`, local compose backup, or `.bak` committed: **NO**