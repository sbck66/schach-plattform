-- Eröffnungsdatenbank (Version 0.4.0)
-- Je Stellung (pos_key) und Zug die Ergebnisse aus Sicht Weiß.
-- source: 1 = Meisterpartien, 2 = Online-Partien (Lichess)
-- pos_key: erste 8 Byte (vorzeichenbehaftet) von SHA-1 über die ersten vier FEN-Felder

CREATE TABLE IF NOT EXISTS explorer_move (
    source  TINYINT UNSIGNED  NOT NULL,
    pos_key BIGINT            NOT NULL,
    move    CHAR(5)           NOT NULL,
    white   INT UNSIGNED      NOT NULL,
    draws   INT UNSIGNED      NOT NULL,
    black   INT UNSIGNED      NOT NULL,
    avg_elo SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (source, pos_key, move)
) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin;
