import { describe, expect, it } from 'vitest';
import { captured } from '../src/lib/material';

describe('geschlagene Steine', () => {
  it('Grundstellung: nichts geschlagen', () => {
    expect(captured('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1')).toEqual({ white: [], black: [], diff: 0 });
  });
  it('zählt geschlagene Figuren und Materialvorteil', () => {
    // Weiß hat einen Springer verloren, Schwarz zwei Bauern
    const c = captured('rnbqkbnr/pp1p1ppp/8/8/8/8/PPPPPPPP/R1BQKBNR w KQkq - 0 1');
    expect(c.white).toEqual(['knight']);
    expect(c.black).toEqual(['pawn', 'pawn']);
    expect(c.diff).toBe(-1);
  });
  it('Umwandlung: zweite Dame zählt nicht als geschlagener Bauer', () => {
    const c = captured('4k3/8/8/8/8/8/8/QQ2K3 w - - 0 1');
    expect(c.white).toEqual(['rook', 'rook', 'bishop', 'bishop', 'knight', 'knight', 'pawn', 'pawn', 'pawn', 'pawn', 'pawn', 'pawn', 'pawn']);
    expect(c.diff).toBe(18);
  });
});
