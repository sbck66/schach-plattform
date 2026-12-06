-- Version 2.1.0: gespeicherte Partien und Analysebretter.

-- Ein Zurücksetzen dieses Updates löscht die Partien nicht, sondern benennt die Tabelle in
-- partie_gesichert um (siehe .down.sql). Beim erneuten Einspielen kommen sie von dort zurück.

CREATE TABLE IF NOT EXISTS partie (
    id         INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
    art        VARCHAR(10)   NOT NULL,             -- spiel | analyse | import
    titel      VARCHAR(200)  NOT NULL DEFAULT '',
    weiss      VARCHAR(100)  NOT NULL DEFAULT '',
    schwarz    VARCHAR(100)  NOT NULL DEFAULT '',
    ergebnis   VARCHAR(7)    NOT NULL DEFAULT '*',
    eco        VARCHAR(3)    NOT NULL DEFAULT '',
    eroeffnung VARCHAR(200)  NOT NULL DEFAULT '',
    datum      DATE          NULL,
    zuege      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    laufend    TINYINT(1)    NOT NULL DEFAULT 0,  -- Computerpartie noch nicht beendet
    pgn        MEDIUMTEXT    NOT NULL,
    stand      TEXT          NULL,                 -- JSON: Stufe, Farbe, Uhren einer laufenden Partie
    erstellt   DATETIME      NOT NULL,
    geaendert  DATETIME      NOT NULL,
    KEY idx_geaendert (geaendert),
    KEY idx_art (art, geaendert)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS partie_gesichert (
    id         INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
    art        VARCHAR(10)   NOT NULL,             -- spiel | analyse | import
    titel      VARCHAR(200)  NOT NULL DEFAULT '',
    weiss      VARCHAR(100)  NOT NULL DEFAULT '',
    schwarz    VARCHAR(100)  NOT NULL DEFAULT '',
    ergebnis   VARCHAR(7)    NOT NULL DEFAULT '*',
    eco        VARCHAR(3)    NOT NULL DEFAULT '',
    eroeffnung VARCHAR(200)  NOT NULL DEFAULT '',
    datum      DATE          NULL,
    zuege      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    laufend    TINYINT(1)    NOT NULL DEFAULT 0,  -- Computerpartie noch nicht beendet
    pgn        MEDIUMTEXT    NOT NULL,
    stand      TEXT          NULL,                 -- JSON: Stufe, Farbe, Uhren einer laufenden Partie
    erstellt   DATETIME      NOT NULL,
    geaendert  DATETIME      NOT NULL,
    KEY idx_geaendert (geaendert),
    KEY idx_art (art, geaendert)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO partie SELECT * FROM partie_gesichert;
DROP TABLE partie_gesichert;
