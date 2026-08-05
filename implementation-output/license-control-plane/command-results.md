# Command Results

This file records executed verification commands without secrets.

## Phase 0 — baseline

| Command | Exit | Tests / assertions | Duration | Result |
|---|---:|---:|---:|---|
| Server targeted PHPUnit: activation, heartbeat, deactivation, signing and offline classes | 0 | 49 / 334 | 11.132 s | PASS |
| Client targeted PHPUnit: Licensing plus restore/import classes | 0 | 200 / 906 | 55.571 s | PASS |
| Server full PHPUnit suite | 0 | 125 / 648 | 17.505 s | PASS |
| Client full PHPUnit suite | 0 | 1,000 / 5,075 | 154.373 s | PASS |

Isolation evidence:

- Server `phpunit.xml` and `tests/bootstrap.php` force MySQL database `decor_license_server_testing`, array cache/session, sync queue, and testing environment.
- Decor Office `phpunit.xml` forces SQLite `:memory:`, array cache/session/mail, sync queue, and disabled enforcement by default.
- Result caching was disabled for all four runs.

No failures occurred.
