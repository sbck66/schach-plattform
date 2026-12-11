/**
 * Laufende Engine-Analyse für die Analyse-Ansicht (Bewertungsleiste und Hauptvariante).
 * Bewertungen werden aus Sicht von Weiß geliefert und pro Stellung zwischengespeichert.
 */
import type { Engine } from './engine';

export interface Evaluation {
  fen: string;
  depth: number;
  /** Centipawns aus Sicht von Weiß */
  cp?: number;
  /** Matt in n aus Sicht von Weiß (positiv: Weiß setzt matt) */
  mate?: number;
  /** Hauptvariante als UCI-Züge */
  pv: string[];
  final: boolean;
}

export const MAX_DEPTH = 22;

export class Analyzer {
  private token = 0;
  private cache = new Map<string, Evaluation>();

  /** depth: Suchtiefe (Analyse 22, beim Spielen geringer, damit Handy und Computergegner nicht gebremst werden) */
  constructor(
    private getEngine: () => Engine,
    private depth = MAX_DEPTH,
  ) {}

  cached(fen: string): Evaluation | undefined {
    return this.cache.get(fen);
  }

  /** Startet die Analyse einer Stellung; eine laufende Analyse wird abgebrochen. */
  async analyze(fen: string, onUpdate: (e: Evaluation) => void): Promise<void> {
    const my = ++this.token;
    const hit = this.cache.get(fen);
    if (hit) onUpdate(hit);
    if (hit?.final) return;
    const engine = this.getEngine();
    engine.stop();
    await engine.setOptions({ UCI_LimitStrength: false, 'Skill Level': 20, MultiPV: 1 });
    if (my !== this.token) return;
    const blackToMove = fen.split(' ')[1] === 'b';
    const sign = blackToMove ? -1 : 1;
    let last: Evaluation | undefined;
    await engine.search({ fen, depth: this.depth }, (lines) => {
      const l = lines[0];
      if (my !== this.token || !l || l.depth < 1) return;
      last = {
        fen,
        depth: l.depth,
        cp: l.cp !== undefined ? l.cp * sign : undefined,
        mate: l.mate !== undefined ? l.mate * sign : undefined,
        pv: l.pv,
        final: false,
      };
      if (!hit || last.depth >= hit.depth) onUpdate(last);
    });
    if (last && my === this.token) {
      last = { ...last, final: true };
      this.cache.set(fen, last);
      onUpdate(last);
    } else if (last && (!hit || last.depth > hit.depth)) {
      this.cache.set(fen, last);
    }
  }

  stop(): void {
    this.token++;
  }
}

/** Gewinnwahrscheinlichkeit für Weiß zwischen 0 und 1 (Formel wie bei Lichess). */
export function whiteWinShare(e: Pick<Evaluation, 'cp' | 'mate'> | undefined): number {
  if (!e) return 0.5;
  if (e.mate !== undefined) return e.mate > 0 ? 1 : e.mate < 0 ? 0 : 0.5;
  const cp = Math.max(-1000, Math.min(1000, e.cp ?? 0));
  return 1 / (1 + Math.exp(-0.00368208 * cp));
}

/** Anzeige wie „+0,35“, „−1,20“ oder „#3“ / „#−2“. */
export function formatEval(e: Pick<Evaluation, 'cp' | 'mate'> | undefined): string {
  if (!e) return '…';
  if (e.mate !== undefined) return e.mate === 0 ? '#' : e.mate > 0 ? `#${e.mate}` : `#−${-e.mate}`;
  const v = (e.cp ?? 0) / 100;
  const s = Math.abs(v).toFixed(2).replace('.', ',');
  return v > 0.004 ? `+${s}` : v < -0.004 ? `−${s}` : '0,00';
}
