# Changelog

## 1.0.2 — 2026-12-02
- Retire direct simulator callbacks; use existing HTTPS heartbeat on port 443.
- Add persistent command queue and idempotent PONG acknowledgement.
- Add schema 1.0.1 and non-destructive migration.
- Relay v1.0.3 polls for commands and retains unconfirmed acknowledgements.
- Admin displays queued versus acknowledged commands.
- Runtime qualification pending.

## 1.0.1 — 2026-12-02
- Persist relay heartbeat metadata and counts.
- Add protected administration, schema tracking and data lifecycle.
- Public source baseline with private credential placeholders.
- Relay v1.0.0: automatic heartbeat and secure URL acquisition.

## 1.0.0 — 2026-12-02
- Initial authenticated HTTPS heartbeat and default-deny communications controller.
