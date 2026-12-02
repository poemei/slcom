# slcom
Second Life Communications for Sparkles Entertainment

ChAoS MVC 1.2.2 user module, version 1.0.1; schema 1.0.0.
Install PHP module files under /user/modules/slcom/ and configure a private shared credential in the controller and private relay script. Public source deliberately refuses authentication until configured. Never commit credentials or distribute the relay key in public HUDs.

Use /admin/slcom (Level 7 with module access) to install SQL and inspect relay records. Existing relay rows are preserved by initial schema installation. No Core or .htaccess modifications are required.

POST /slcom/api supports heartbeat only. Ordinary browser access is denied. Simulator headers are preliminary checks, not cryptographic proof of origin.

The LSL relay acquires a secure inbound URL but does not register it yet. Inbound requests are refused. See context.txt for qualification status.

This repository is a reconstructed, credential-free baseline from the development conversation, not a byte-for-byte export of production files. Runtime qualification and human approval of this baseline remain pending.
