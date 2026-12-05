import { describe, expect, it } from 'vitest';
import { Game, germanSan } from '../src/lib/game';

const playAll = (g: Game, moves: string) => {
  for (const m of moves.split(' ')) {
    expect(g.play(m), `Zug ${m}`).toBeDefined();
  }
};

describe('Game', () => {
  it('lehnt illegale Züge ab', () => {
    const g = new Game();
    expect(g.play('e2e5')).toBeUndefined();
    expect(g.play('e7e5')).toBeUndefined();
  });

  it('erkennt Schachmatt (Narrenmatt)', () => {
    const g = new Game();
    playAll(g, 'f2f3 e7e5 g2g4 d8h4');
    expect(g.outcome).toEqual({ winner: 'black', reason: 'checkmate' });
    expect(g.lastPly?.san).toBe('Qh4#');
  });

  it('Rochade: e1g1 und e1h1 werden akzeptiert, Ausgabe immer e1g1', () => {
    const g = new Game('r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1');
    expect(g.play('e1h1')?.uci).toBe('e1g1');
    expect(g.play('e8c8')?.uci).toBe('e8c8');
    expect(g.plies.map((p) => p.san)).toEqual(['O-O', 'O-O-O']);
    expect(g.fen.startsWith('2kr3r/8/8/8/8/8/8/R4RK1')).toBe(true);
  });

  it('En passant', () => {
    const g = new Game();
    playAll(g, 'e2e4 a7a6 e4e5 d7d5');
    const p = g.play('e5d6');
    expect(p?.capture).toBe(true);
    expect(p?.san).toBe('exd6');
  });

  it('Bauernumwandlung', () => {
    const g = new Game('8/P7/8/8/8/8/8/k6K w - - 0 1');
    expect(g.needsPromotion('a7', 'a8')).toBe(true);
    expect(g.play('a7a8n')?.san).toBe('a8=N');
    expect(germanSan('a8=N')).toBe('a8=S');
  });

  it('Patt', () => {
    const g = new Game('7k/5Q2/6K1/8/8/8/8/8 w - - 0 1');
    playAll(g, 'f7f6');
    expect(g.outcome).toBeUndefined();
    const g2 = new Game('7k/8/6K1/8/8/8/8/5Q2 w - - 0 1');
    playAll(g2, 'f1f7');
    expect(g2.outcome?.reason).toBe('stalemate');
  });

  it('dreifache Stellungswiederholung', () => {
    const g = new Game();
    playAll(g, 'g1f3 g8f6 f3g1 f6g8 g1f3 g8f6 f3g1');
    expect(g.outcome).toBeUndefined();
    playAll(g, 'f6g8');
    expect(g.outcome?.reason).toBe('threefold');
  });

  it('50-Züge-Regel', () => {
    const g = new Game('7k/8/8/8/8/8/8/R6K w - - 98 80');
    playAll(g, 'a1a2');
    expect(g.outcome).toBeUndefined();
    playAll(g, 'h8g8');
    expect(g.outcome?.reason).toBe('fiftyMoves');
  });

  it('ungenügendes Material', () => {
    const g = new Game('7k/8/8/8/8/8/6r1/6NK w - - 0 1');
    playAll(g, 'h1g2');
    expect(g.outcome?.reason).toBe('insufficient');
    const g1 = new Game('7k/8/8/8/8/8/6r1/6RK w - - 0 1');
    playAll(g1, 'h1g2');
    expect(g1.outcome).toBeUndefined();
    const g2 = new Game('7k/8/8/8/8/8/6n1/7K w - - 0 1');
    playAll(g2, 'h1g2');
    expect(g2.outcome?.reason).toBe('insufficient');
  });

  it('Zeitüberschreitung gegen König allein ist Remis', () => {
    const g = new Game('7k/8/8/8/8/8/8/1Q5K w - - 0 1');
    g.flag('black');
    expect(g.outcome).toEqual({ winner: 'white', reason: 'timeout' });
    const g2 = new Game('7k/8/8/8/8/8/8/1Q5K w - - 0 1');
    g2.flag('white');
    expect(g2.outcome).toEqual({ reason: 'timeoutVsInsufficient' });
  });

  it('Zurücknehmen und Notation', () => {
    const g = new Game();
    playAll(g, 'e2e4 e7e5 g1f3');
    expect(g.moveRows()).toEqual([[1, 'e4', 'e5'], [2, 'Sf3', undefined]]);
    g.undo(2);
    expect(g.plies.length).toBe(1);
    expect(g.turn).toBe('black');
  });
});
