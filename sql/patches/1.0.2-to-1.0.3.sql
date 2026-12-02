CREATE TABLE IF NOT EXISTS slcom_distribution (
    command_uuid CHAR(36) NOT NULL,
    avatar_uuid CHAR(36) NOT NULL,
    message VARCHAR(600) NOT NULL,
    PRIMARY KEY (command_uuid),
    KEY idx_avatar (avatar_uuid),
    CONSTRAINT fk_slcom_distribution_command FOREIGN KEY (command_uuid) REFERENCES slcom_commands(command_uuid) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
