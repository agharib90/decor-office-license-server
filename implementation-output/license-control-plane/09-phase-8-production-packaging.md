# Phase 8 — production packaging and hardening

Added independent production images and Compose configuration with immutable image inputs, canonical HTTPS requirement, non-root application and proxy users, no source mounts, read-only roots, no-exec tmpfs, dropped capabilities, no-new-privileges, resource/PID limits, external secrets, MySQL CA verification, private-storage denial, service health checks, and identical application configuration for API, queue, and scheduler.

The local example now identifies `http://localhost:7777`; the user's pre-existing local Compose port change remains uncommitted and preserved. No production deployment, secret operation, runtime migration, or runtime volume action occurred.
