# Remaining risks and accepted boundaries

No open Critical/High implementation defect remains.

| Boundary | Level | Treatment |
|---|---|---|
| Permanently disconnected perpetual artifact cannot be recalled immediately | Medium inherent | Prefer bounded validity; identity-verified transfer; offline-expiry-pending |
| KMS/secrets/RBAC/TLS CA/alerts/offsite target are environment-specific | Medium gate | Configure and independently verify before pilot |
| Restore proof used isolated test data, not production-sized dump | Medium ops | Rehearse representative volume; measure RPO/RTO |
| Transaction concurrency not production load-tested | Medium ops | Staged contention/pool/rate-limit test |
| Clock trust needs UTC/NTP and persisted trusted time | Low/Medium | Monitor skew; field remediation; never widen ad hoc |
| Legacy v1 intentionally available | Medium compatibility | Commercial tenants use v2; monitor and publish deprecation plan |
| Audit immutability also relies on DB grants | Medium config | Separate users, deny runtime audit UPDATE/DELETE, test grants |

Any failed pilot gate is no-go, not permission to weaken v2 validation.