import { describe, expect, it } from 'vitest';
import raw from '../src/data/eroeffnungen.json';
import { Openings, epd } from '../src/lib/openings';
import { percentages } from '../src/lib/explorer';
import { AnalysisTree, positionFromFen } from '../src/lib/tree';
import { INITIAL_FEN } from 'chessops/fen';
import { parseUci } from 'chessops/util';
import type { NormalMove } from 'chessops/types';

const o = new Openings(raw as unknown as [string, string, string, string, string][]);

const fensOf = (ucis: string[]) => {
  const t = AnalysisTree.fromMoves(INITIAL_FEN, ucis);
  return [t.root, ...t.path(t.lineEnd(t.root))].map((n) => n.fen);
};

describe('Eröffnungsnamen', () => {
  it('erkennt die Berliner Verteidigung (C65) auf Deutsch', () => {
    const f = fensOf(['e2e4', 'e7e5', 'g1f3', 'b8c6', 'f1b5', 'g8f6']);
    const x = o.forLine(f)!;
    expect(x.eco).toBe('C65');
    expect(x.name).toBe('Spanische Partie: Berliner Verteidigung');
  });

  it('nimmt bei unbenannten Folgezügen den letzten bekannten Namen', () => {
    const f = fensOf(['e2e4', 'c7c5', 'g1f3', 'd7d6', 'd2d4', 'c5d4', 'f3d4', 'g8f6', 'b1c3', 'a7a6', 'h2h3', 'h7h6']);
    expect(o.forLine(f)?.name).toMatch(/^Sizilianische Verteidigung: Najdorf-Variante/);
  });

  it('en passant zählt nur, wenn es schlagbar ist (wie in der Datenbank)', () => {
    expect(epd(fensOf(['e2e4']).at(-1)!)).toBe('rnbqkbnr/pppppppp/8/8/4P3/8/PPPP1PPP/RNBQKBNR b KQkq -');
    expect(epd(fensOf(['e2e4', 'c7c5', 'e4e5', 'd7d5']).at(-1)!)).toMatch(/ w KQkq d6$/);
  });

  it('findet Eröffnungen über Name oder ECO-Code', () => {
    expect(o.search('spanische berliner').some((x) => x.eco === 'C65')).toBe(true);
    expect(o.search('B90')[0].eco).toBe('B90');
    expect(o.search('Ruy Lopez')[0].name).toMatch(/^Spanische Partie/);
  });
});

describe('Zugstatistik', () => {
  it('Prozente ergeben 100', () => {
    expect(percentages({ white: 1, draws: 1, black: 1 })).toEqual([33, 34, 33]);
    expect(percentages({ white: 0, draws: 0, black: 0 })).toEqual([0, 0, 0]);
  });

  it('Rochade aus der Datenbank (e1g1) wird als legaler Zug erkannt', () => {
    const fen = 'r1bqkbnr/pppp1ppp/2n5/1B2p3/4P3/5N2/PPPP1PPP/RNBQK2R w KQkq - 4 4';
    const m = AnalysisTree.normalize(positionFromFen(fen), parseUci('e1g1') as NormalMove);
    expect(m).toBeDefined();
  });
});
