# slcom
Second Life Communications for Sparkles Entertainment

ChAoS MVC 1.2.2 user module, version 1.0.2; schema 1.0.1; relay script 1.0.3.

Install PHP module files under /user/modules/slcom/ including sql/patches. Configure the same private shared credential in the controller relay_secret() and private relay script SECRET. Public source deliberately refuses authentication until configured. Never commit credentials or distribute the relay key in public HUDs.

Use /admin/slcom (Level 7 with module access) to install or update SQL and inspect relay records. The 1.0.0-to-1.0.1 migration adds a persistent command queue without deleting relay records. No Core or .htaccess modifications are required.

POST /slcom/api uses HTTPS on port 443. Relay-initiated heartbeat requests carry acknowledgements and retrieve queued commands. Ordinary browser access is denied. Simulator headers are preliminary checks, not cryptographic proof of origin.

The Ping Relay admin button queues a command. PONG VERIFIED appears only after a matching relay acknowledgement. Refresh the relay tab to see status. Direct simulator callbacks are retired.

See context.txt for qualification status. This baseline was reconstructed from the development conversation; live deployment and runtime qualification remain pending for the queue.
