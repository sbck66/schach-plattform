/** Geschlagene Steine und Figuren aus einer Stellung ableiten (Vergleich mit der Grundaufstellung). */
import { parseFen } from 'chessops/fen';
import type { Color, Role } from 'chessops/types';

export const ROLES: Role[] = ['queen', 'rook', 'bishop', 'knight', 'pawn'];
const START: Record<Role, number> = { king: 1, queen: 1, rook: 2, bishop: 2, knight: 2, pawn: 8 };
export const VALUE: Record<Role, number> = { king: 0, queen: 9, rook: 5, bishop: 3, knight: 3, pawn: 1 };

export interface Captured {
  /** geschlagene Steine/Figuren je Farbe, wertvollste zuerst */
  white: Role[];
  black: Role[];
  /** Materialvorteil aus Sicht Weiß (positiv = Weiß vorn) */
  diff: number;
}

export function captured(fen: string): Captured {
  const board = parseFen(fen).unwrap().board;
  const out: Captured = { white: [], black: [], diff: 0 };
  for (const color of ['white', 'black'] as Color[]) {
    const count = (r: Role) => board.pieces(color, r).size();
    // Umwandlungen: zusätzliche Figuren gehen auf Kosten von Bauern.
    let promoted = 0;
    for (const r of ROLES) if (r !== 'pawn') promoted += Math.max(0, count(r) - START[r]);
    for (const r of ROLES) {
      const expected = r === 'pawn' ? START.pawn - promoted : START[r];
      for (let i = count(r); i < expected; i++) out[color].push(r);
      out.diff += (color === 'white' ? 1 : -1) * VALUE[r] * count(r);
    }
  }
  return out;
}
