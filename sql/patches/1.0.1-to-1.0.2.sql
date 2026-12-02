CREATE TABLE IF NOT EXISTS slcom_subscribers (
    avatar_uuid CHAR(36) NOT NULL,
    subscribed TINYINT(1) NOT NULL DEFAULT 1,
    last_request_uuid CHAR(36) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (avatar_uuid),
    KEY idx_subscribed (subscribed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
