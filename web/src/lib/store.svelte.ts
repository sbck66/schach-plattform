import type { Art } from './partien';
/** Gemeinsamer Zustand für alle Ansichten. */
import { applyBoardSize, loadSettings, saveSettings, type Settings } from './settings';
import { setSound } from './sound';

export const settings: Settings = $state(loadSettings());
setSound(settings.sound);
applyBoardSize(settings.boardSize);

export function persistSettings(): void {
  setSound(settings.sound);
  saveSettings($state.snapshot(settings));
}

/** Übergabe einer gespielten Partie an die Analyse-Ansicht. */
export interface Handoff {
  startFen: string;
  moves: string[];
  headers: Map<string, string>;
  /** Gespeicherte Partie aus „Meine Partien“ (PGN mit Varianten) */
  pgn?: string;
  doc?: { id: number; titel: string; art: Art };
}

export const handoff: { game?: Handoff } = {};
