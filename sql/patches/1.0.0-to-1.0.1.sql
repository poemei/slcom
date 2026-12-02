/* [AI:GPT-6.2 | 2026-12-02] */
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
/* [End AI:GPT-6.2] */
