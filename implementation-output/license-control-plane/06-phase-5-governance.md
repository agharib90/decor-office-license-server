# Phase 5 - authorization and state governance

Vendor users now carry an explicit JSON permission grant selected from the
declared catalog. New `admin` accounts receive a non-sensitive baseline or an
explicit command-supplied subset; `system_admin` is reserved for super-admin.
Transfer review and approval are distinct middleware abilities, and transfer
approval/rejection still require current-password verification inside the
locked service transaction. License revocation has its own route grant.

Accounts created before the permissions migration have `null` grants and use a
documented compatibility bridge based on their existing portal role. New
accounts always persist an array, so the role name alone grants no sensitive
permission. Operators should migrate legacy accounts to explicit arrays before
removing this bridge in a later compatibility release.

Commercial status precedence is centralized: terminal/non-active installation,
revoked/expired license, or elapsed expiry yields revoked; inactive customer,
inactive product, or suspension yields suspended; only then can active be
issued. `transferred` is therefore reachable and terminal for lease issuance.

Decor Office no longer contains a known initial password. First-run tenant and
system-owner credentials are generated randomly, stored only as password
hashes, displayed once through the secure CLI handoff, and forced to change.
Repeated bootstrap neither resets nor reveals an existing credential.
