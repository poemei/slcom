# SLCOM protocol

HTTPS POST /slcom/api on port 443. Content-Type application/json; X-SLCOM-Key carries the private relay credential. Production shard and valid object and owner UUID headers are required. These headers are not independent cryptographic proof of origin.

Legacy heartbeat: {"action":"heartbeat"}.

Queue heartbeat: {"action":"heartbeat","queue_protocol":"1","endpoint":null}.
The protocol marker is a JSON string. Endpoint null clears retired inbound URL metadata.

The server returns status=success, service=SLCOM, action=heartbeat, persisted=true, timestamp, queue_ready (boolean), command (null or object containing id and action), and acknowledged (null or command UUID). Only ping is supported.

To acknowledge a ping, include "pong":"<command UUID>" in the next heartbeat. PHP scopes acknowledgement to the registered relay and owner and records it idempotently. The relay retains pending PONG locally until the server confirms it. Delivery is at least once, not exactly once. A PING is not marked verified merely because it was queued.

Administrative queue creation requires Level 7/module access and CSRF. No simulator inbound URL, outbound PHP cURL, or additional port is needed. Schema 1.0.1 is required for queue delivery; legacy heartbeat continues during migration. Authentication failures return HTTP 403. Do not commit secrets.
