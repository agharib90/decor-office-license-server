# Runtime secrets

Keep private signing keys and other production secrets outside Git and
outside Docker images.

The planned production mount is:

```text
/run/secrets/license_private_key
```

Only the public verification key may be distributed to client
applications.