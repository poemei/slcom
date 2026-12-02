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

CREATE TABLE IF NOT EXISTS slcom_schema (
    id TINYINT UNSIGNED NOT NULL,
    schema_version VARCHAR(32) NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO slcom_schema (id, schema_version)
VALUES (1, '1.0.0')
ON DUPLICATE KEY UPDATE id = 1;
/* [End AI:GPT-6.2] */
