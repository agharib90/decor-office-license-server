# Transfer and device replacement

1. Restore the verified backup in `device_replacement` mode. Decor Office
   preserves the destination identity and X25519 key, neutralizes imported
   license documents and leases, and enters read-only mode.
2. Run `php artisan license:transfer --restore-id=<restore UUID>`. The command
   submits public restore evidence and stores the returned claim encrypted on
   the protected license disk.
3. A separated portal operator reviews old/new identities, evidence, expiry,
   capacity, and the offline recall warning. Approval requires the operator's
   current password.
4. The server atomically transfers authority and seals a new credential for the
   destination public key. The source credential and lease are revoked.
5. Run `php artisan license:transfer --poll`. Only a completed result is
   installed after Ed25519 signature verification; the pending claim is then
   removed.

For online-managed subscription/trial licenses, the old device is rejected at
its next server contact and cannot renew beyond its last signed lease/grace
bound. For perpetual offline licenses, future issuance is blocked but an
already exported old file cannot be recalled remotely.
