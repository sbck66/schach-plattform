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

export const TIME_CONTROLS: TimeControl[] = [
  { id: 'none', name: 'Ohne Zeitlimit', minutes: 0, increment: 0 },
  { id: '3+2', name: 'Blitz 3 + 2', minutes: 3, increment: 2 },
  { id: '5+0', name: 'Blitz 5 + 0', minutes: 5, increment: 0 },
  { id: '10+0', name: 'Rapid 10 + 0', minutes: 10, increment: 0 },
  { id: '15+10', name: 'Rapid 15 + 10', minutes: 15, increment: 10 },
];

export const timeControlById = (id: string): TimeControl => TIME_CONTROLS.find((t) => t.id === id) ?? TIME_CONTROLS[0];
