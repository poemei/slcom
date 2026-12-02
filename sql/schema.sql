/* [AI:GPT-6.2 | 2026-12-02] */
CREATE TABLE IF NOT EXISTS slcom_relays (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    object_uuid CHAR(36) NOT NULL,
    owner_uuid CHAR(36) NOT NULL,
    object_name VARCHAR(255) NOT NULL DEFAULT '',
    region VARCHAR(255) NOT NULL DEFAULT '',
    shard VARCHAR(32) NOT NULL DEFAULT '',
    endpoint VARCHAR(512) DEFAULT NULL,
    first_seen DATETIME NOT NULL,
    last_seen DATETIME NOT NULL,
    heartbeat_count BIGINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_object_uuid (object_uuid),
    KEY idx_owner_uuid (owner_uuid),
    KEY idx_last_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slcom_commands (
    command_uuid CHAR(36) NOT NULL,
    relay_id BIGINT UNSIGNED NOT NULL,
    relay_owner_uuid CHAR(36) NOT NULL,
    command VARCHAR(32) NOT NULL,
    created_at DATETIME NOT NULL,
    acknowledged_at DATETIME DEFAULT NULL,
    PRIMARY KEY (command_uuid),
    KEY idx_relay_pending (relay_id, relay_owner_uuid, acknowledged_at, created_at),
    CONSTRAINT fk_slcom_command_relay FOREIGN KEY (relay_id) REFERENCES slcom_relays(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slcom_subscribers (
    avatar_uuid CHAR(36) NOT NULL,
    subscribed TINYINT(1) NOT NULL DEFAULT 1,
    last_request_uuid CHAR(36) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (avatar_uuid),
    KEY idx_subscribed (subscribed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slcom_distribution (
    command_uuid CHAR(36) NOT NULL,
    avatar_uuid CHAR(36) NOT NULL,
    message VARCHAR(600) NOT NULL,
    PRIMARY KEY (command_uuid),
    KEY idx_avatar (avatar_uuid),
    CONSTRAINT fk_slcom_distribution_command FOREIGN KEY (command_uuid) REFERENCES slcom_commands(command_uuid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS slcom_schema (
    id TINYINT UNSIGNED NOT NULL,
    schema_version VARCHAR(32) NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO slcom_schema (id, schema_version)
VALUES (1, '1.0.3')
ON DUPLICATE KEY UPDATE id = 1;
/* [End AI:GPT-6.2] */
