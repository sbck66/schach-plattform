-- Version 2.0.0: private Plattform – Tokens für „angemeldet bleiben“.
-- In der Datenbank steht nur ein SHA-256-Hash des Prüfwerts; das Cookie allein ist hier nicht ablesbar.

CREATE TABLE IF NOT EXISTS anmelde_token (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    selector   CHAR(24)     NOT NULL,
    token_hash CHAR(64)     NOT NULL,
    expires_at DATETIME     NOT NULL,
    created_at DATETIME     NOT NULL,
    last_used  DATETIME     NOT NULL,
    agent      VARCHAR(190) NOT NULL DEFAULT '',
    UNIQUE KEY uq_selector (selector),
    KEY idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
