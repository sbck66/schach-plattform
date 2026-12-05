-- Grundtabellen der Schachplattform (Version 0.1.0)

CREATE TABLE IF NOT EXISTS update_log (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    created_at   DATETIME     NOT NULL,
    action       VARCHAR(32)  NOT NULL,
    status       VARCHAR(32)  NOT NULL,
    from_version VARCHAR(32)  NULL,
    to_version   VARCHAR(32)  NULL,
    message      TEXT         NULL,
    KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ip_hash    CHAR(64)     NOT NULL,
    created_at DATETIME     NOT NULL,
    KEY idx_ip_time (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    k VARCHAR(64) NOT NULL PRIMARY KEY,
    v TEXT        NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
