-- Version 2.3.0: Mensch gegen Mensch – Online- und Fernschachpartien mit Einladungslink.
-- Wie bei 0004: Zurücksetzen benennt die Tabelle nur um (duell_gesichert), erneutes Einspielen holt sie zurück.

CREATE TABLE IF NOT EXISTS duell (
    id         INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
    token      CHAR(32)      NOT NULL,             -- geheimer Teil des Einladungslinks
    host_farbe CHAR(1)       NOT NULL,             -- w | b (Farbe des Betreibers)
    gast_name  VARCHAR(60)   NOT NULL DEFAULT '',  -- leer: Einladung noch nicht angenommen
    gast_email VARCHAR(190)  NOT NULL DEFAULT '',
    start_fen  VARCHAR(100)  NOT NULL,
    zuege      TEXT          NOT NULL,             -- UCI, durch Leerzeichen getrennt
    status     VARCHAR(10)   NOT NULL DEFAULT 'laeuft',  -- laeuft | beendet
    ergebnis   VARCHAR(7)    NOT NULL DEFAULT '*',
    grund      VARCHAR(20)   NOT NULL DEFAULT '',
    modus      VARCHAR(5)    NOT NULL,             -- ohne | uhr | fern
    minuten    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    inkrement  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    tage       TINYINT UNSIGNED  NOT NULL DEFAULT 0,
    uhr_w      BIGINT        NOT NULL DEFAULT 0,   -- Restzeit in ms (Stand beim letzten Zug)
    uhr_b      BIGINT        NOT NULL DEFAULT 0,
    zug_zeit   BIGINT        NOT NULL DEFAULT 0,   -- Zeitpunkt des letzten Zugs in ms
    remis      CHAR(1)       NOT NULL DEFAULT '',  -- Remisangebot von w | b
    version    INT UNSIGNED  NOT NULL DEFAULT 0,
    partie_id  INT UNSIGNED  NULL,                 -- Eintrag in „Meine Partien“ nach Ende
    erstellt   DATETIME      NOT NULL,
    geaendert  DATETIME      NOT NULL,
    UNIQUE KEY uq_token (token),
    KEY idx_status (status, geaendert)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS duell_gesichert (
    id         INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
    token      CHAR(32)      NOT NULL,             -- geheimer Teil des Einladungslinks
    host_farbe CHAR(1)       NOT NULL,             -- w | b (Farbe des Betreibers)
    gast_name  VARCHAR(60)   NOT NULL DEFAULT '',  -- leer: Einladung noch nicht angenommen
    gast_email VARCHAR(190)  NOT NULL DEFAULT '',
    start_fen  VARCHAR(100)  NOT NULL,
    zuege      TEXT          NOT NULL,             -- UCI, durch Leerzeichen getrennt
    status     VARCHAR(10)   NOT NULL DEFAULT 'laeuft',  -- laeuft | beendet
    ergebnis   VARCHAR(7)    NOT NULL DEFAULT '*',
    grund      VARCHAR(20)   NOT NULL DEFAULT '',
    modus      VARCHAR(5)    NOT NULL,             -- ohne | uhr | fern
    minuten    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    inkrement  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    tage       TINYINT UNSIGNED  NOT NULL DEFAULT 0,
    uhr_w      BIGINT        NOT NULL DEFAULT 0,   -- Restzeit in ms (Stand beim letzten Zug)
    uhr_b      BIGINT        NOT NULL DEFAULT 0,
    zug_zeit   BIGINT        NOT NULL DEFAULT 0,   -- Zeitpunkt des letzten Zugs in ms
    remis      CHAR(1)       NOT NULL DEFAULT '',  -- Remisangebot von w | b
    version    INT UNSIGNED  NOT NULL DEFAULT 0,
    partie_id  INT UNSIGNED  NULL,                 -- Eintrag in „Meine Partien“ nach Ende
    erstellt   DATETIME      NOT NULL,
    geaendert  DATETIME      NOT NULL,
    UNIQUE KEY uq_token (token),
    KEY idx_status (status, geaendert)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO duell SELECT * FROM duell_gesichert;
DROP TABLE duell_gesichert;
