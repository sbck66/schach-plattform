/**
 * Spielstärken der KI. Ab etwa 1320 Elo nutzt Stockfish seine eingebaute Begrenzung,
 * darunter wird die Engine mit geringer Rechentiefe und gezielten Ungenauigkeiten geschwächt.
 * Die Elo-Angaben sind Richtwerte.
 */
export interface Level {
  id: number;
  name: string;
  elo: string;
  /** Eingebaute Elo-Begrenzung von Stockfish */
  uciElo?: number;
  /** Eigene Schwächung: Suchtiefe, Zahl der Kandidaten, erlaubter Verlust in Centipawns, Zufallszug-Anteil */
  weak?: { depth: number; multipv: number; window: number; randomChance: number };
  movetime: number;
}

export const LEVELS: Level[] = [
  { id: 1, name: 'Einsteiger', elo: '≈ 800', weak: { depth: 2, multipv: 6, window: 350, randomChance: 0.15 }, movetime: 0 },
  { id: 2, name: 'Gelegenheitsspieler', elo: '≈ 1100', weak: { depth: 4, multipv: 4, window: 150, randomChance: 0.05 }, movetime: 0 },
  { id: 3, name: 'Vereinsspieler', elo: '≈ 1400', uciElo: 1400, movetime: 400 },
  { id: 4, name: 'Fortgeschritten', elo: '≈ 1700', uciElo: 1700, movetime: 600 },
  { id: 5, name: 'Experte', elo: '≈ 2000', uciElo: 2000, movetime: 800 },
  { id: 6, name: 'Großmeister', elo: '2500 +', movetime: 1200 },
];

export const levelById = (id: number): Level => LEVELS.find((l) => l.id === id) ?? LEVELS[2];

export interface TimeControl {
  id: string;
  name: string;
  /** Minuten pro Spieler, 0 = ohne Zeitlimit */
  minutes: number;
  /** Sekunden Zeitgutschrift pro Zug */
  increment: number;
}

export type TimeCategory = 'Ohne' | 'Bullet' | 'Blitz' | 'Schnellschach' | 'Klassisch';

const tc = (category: TimeCategory, minutes: number, increment: number): TimeControl & { category: TimeCategory } => ({
  id: `${minutes}+${increment}`,
  name: `${minutes} + ${increment}`,
  category,
  minutes,
  increment,
});

/** Bedenkzeiten nach Kategorie (Minuten + Sekunden Gutschrift pro Zug), wie im Vereins- und Online-Schach üblich. */
export const TIME_CONTROLS: (TimeControl & { category: TimeCategory })[] = [
  { id: 'none', name: 'Ohne Zeitlimit', category: 'Ohne', minutes: 0, increment: 0 },
  tc('Bullet', 1, 0),
  tc('Bullet', 2, 1),
  tc('Blitz', 3, 0),
  tc('Blitz', 3, 2),
  tc('Blitz', 5, 0),
  tc('Blitz', 5, 3),
  tc('Schnellschach', 10, 0),
  tc('Schnellschach', 10, 5),
  tc('Schnellschach', 15, 10),
  tc('Schnellschach', 25, 10),
  tc('Klassisch', 30, 0),
  tc('Klassisch', 30, 20),
  tc('Klassisch', 45, 45),
  tc('Klassisch', 60, 30),
  tc('Klassisch', 90, 30),
];

export const TIME_CATEGORIES: TimeCategory[] = ['Ohne', 'Bullet', 'Blitz', 'Schnellschach', 'Klassisch'];

/** Anzeigename mit Kategorie, z. B. „Klassisch 90 + 30“. */
export const timeControlLabel = (t: TimeControl & { category?: TimeCategory }): string =>
  t.id === 'none' ? t.name : `${t.category ?? ''} ${t.name}`.trim();

export const timeControlById = (id: string): TimeControl => TIME_CONTROLS.find((t) => t.id === id) ?? TIME_CONTROLS[0];
