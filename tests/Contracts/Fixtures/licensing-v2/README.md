# Licensing v2 contract fixtures

This is the producer copy of the shared licensing v2 contract. The matching consumer copy lives at the same path in the Decor Office repository. Fixtures are deterministic and contain no real credentials or key material.

The signed-envelope schema version remains `1`; the API request schema version is `2`. Ed25519 signatures use standard Base64 over canonical UTF-8 JSON. X25519 is reserved for encrypted credential delivery during activation.
