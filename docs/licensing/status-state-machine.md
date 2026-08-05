# Licensing status state machine

The control plane evaluates authority in this order:

1. Installation: `revoked`, `transferred`, or any state other than `active`
   prevents an active lease.
2. License terminal state and dates: `revoked`, `expired`, or elapsed
   `expires_at` resolve to revoked.
3. Customer/product governance and license suspension resolve to suspended.
4. Eligible `trial`, `active`, `grace`, and `read_only` license states are
   represented in the signed document; lease issuance never overrides a more
   restrictive parent state.
5. Decor Office independently verifies signatures, installation binding,
   monotonic epoch/sequence, validity dates, and protected-clock state. The most
   restrictive verified result controls write access.

Transfer makes the source installation `transferred`, advances its epoch,
revokes the current credential/lease, and starts the destination at a newer
epoch and sequence 1. A transferred source can never return to active through
the ordinary activation or heartbeat paths.
