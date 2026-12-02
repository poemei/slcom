# SLCOM protocol

HTTPS POST /slcom/api with Content-Type application/json and X-SLCOM-Key containing the private relay credential. Simulator shard must be Production, object and owner UUID headers must be valid. Neither UUID is hardcoded. Only heartbeat is currently supported.

Request: {"action":"heartbeat"}

Success: HTTP 200 with status=success, service=SLCOM, version=1.0.1, action=heartbeat, persisted=true and UTC timestamp. Unauthorized requests: HTTP 403 without body. Persistence errors: HTTP 500 where controllable.

The relay obtains an inbound secure URL, but rejects inbound requests until authentication is implemented. PHP-initiated requests and HUD authorization are not yet supported.
