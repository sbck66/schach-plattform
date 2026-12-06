import { describe, expect, it } from 'vitest';
import { AnalysisTree, notationTokens, validateFen } from '../src/lib/tree';
import { germanSan } from '../src/lib/game';

const PGN = `[Event "Testturnier"]
[White "Anna"]
[Black "Bernd"]
[Result "1-0"]

{Eine kurze Partie.} 1. e4 e5 2. Nf3 (2. f4 exf4 3. Nf3 {Königsgambit}) 2... Nc6 3. Bb5 $1 a6 (3... Nf6 4. O-O) 4. Ba4 1-0

[Event "Zweite"]
[White "C"]
[Black "D"]

1. d4 d5 *`;

describe('AnalysisTree', () => {
  it('liest mehrere Partien mit Varianten, Kommentaren und NAGs', () => {
    const games = AnalysisTree.fromPgn(PGN);
    expect(games.length).toBe(2);
    const { tree, headers, warnings } = games[0];
    expect(warnings).toEqual([]);
    expect(headers.get('White')).toBe('Anna');
    expect(tree.mainline().map((n) => n.san)).toEqual(['e4', 'e5', 'Nf3', 'Nc6', 'Bb5', 'a6', 'Ba4']);
    const nf3 = tree.mainline()[2];
    expect(nf3.parent!.children.map((c) => c.san)).toEqual(['Nf3', 'f4']);
    expect(tree.mainline()[4].nags).toEqual([1]);
    expect(tree.root.comments).toEqual(['Eine kurze Partie.']);
    const castle = tree.mainline()[5].parent!.children[1].children[0];
    expect(castle.san).toBe('O-O');
    expect(castle.uci).toBe('e1g1');
  });

  it('Notation mit Zugnummern und Klammern', () => {
    const { tree } = AnalysisTree.fromPgn(PGN)[0];
    const text = notationTokens(tree, germanSan)
      .map((t) => (t.kind === 'move' ? (t.number ? t.number + ' ' : '') + t.label : t.kind === 'open' ? '(' : t.kind === 'close' ? ')' : `{${t.text}}`))
      .join(' ');
    expect(text).toBe(
      '{Eine kurze Partie.} 1. e4 e5 2. Sf3 ( 2. f4 exf4 3. Sf3 {Königsgambit} ) 2… Sc6 3. Lb5! a6 ( 3… Sf6 4. O-O ) 4. La4',
    );
  });

  it('meldet ungültige Züge und schneidet dort ab', () => {
    const [{ tree, warnings }] = AnalysisTree.fromPgn('1. e4 e5 2. Ke3 Nc6 *');
    expect(tree.mainline().length).toBe(2);
    expect(warnings[0]).toContain('Ke3');
  });

  it('Startstellung aus FEN-Header', () => {
    const [{ tree }] = AnalysisTree.fromPgn('[SetUp "1"]\n[FEN "4k3/8/8/8/8/8/4P3/4K3 b - - 0 30"]\n\n30... Kd7 31. e4 *');
    expect(tree.root.ply).toBe(59);
    const t = notationTokens(tree);
    expect(t[0]).toMatchObject({ kind: 'move', number: '30…', label: 'Kd7' });
    expect(t[1]).toMatchObject({ kind: 'move', number: '31.', label: 'e4' });
  });

  it('Züge hinzufügen, Varianten befördern und löschen, PGN-Export', () => {
    const t = AnalysisTree.fromMoves(undefined as unknown as string, ['e2e4', 'e7e5']);
    const e4 = t.root.children[0];
    expect(t.addMove(e4, 'e7e5')).toBe(e4.children[0]);
    const c5 = t.addMove(e4, 'c7c5')!;
    expect(e4.children.length).toBe(2);
    expect(t.isMainline(c5)).toBe(false);
    t.addMove(c5, 'g1f3');
    expect(t.toPgn()).toContain('1. e4 e5 ( 1... c5 2. Nf3 )');
    t.promote(c5.children[0]);
    expect(t.isMainline(c5)).toBe(true);
    t.remove(c5);
    expect(t.mainline().map((n) => n.san)).toEqual(['e4', 'e5']);
    expect(t.node(c5.id)).toBeUndefined();
    expect(t.addMove(e4, 'e7e4')).toBeUndefined();
  });

  it('PGN-Export und erneuter Import ergeben dieselbe Notation', () => {
    const { tree, headers } = AnalysisTree.fromPgn(PGN)[0];
    const again = AnalysisTree.fromPgn(tree.toPgn(headers))[0];
    expect(notationTokens(again.tree).map((t) => (t.kind === 'move' ? t.label : t.kind))).toEqual(
      notationTokens(tree).map((t) => (t.kind === 'move' ? t.label : t.kind)),
    );
  });

  it('FEN-Prüfung', () => {
    expect(validateFen('8/8/8/8/8/8/8/8 w - - 0 1')).toBeDefined();
    expect(validateFen('quatsch')).toBeDefined();
    expect(validateFen('4k3/8/8/8/8/8/8/4K3 w - - 0 1')).toBeUndefined();
  });
});

import { gameTitle, parsePgnGames } from '../src/lib/tree';
describe('Partieliste', () => {
  it('Titel', () => {
    const g = parsePgnGames(PGN);
    expect(gameTitle(g[0].headers, 0)).toBe('1. Anna – Bernd (Testturnier) 1-0');
    expect(gameTitle(new Map([['White', '?'], ['Date', '2024.??.??']]), 4)).toBe('5. Weiß – Schwarz (2024)');
  });
});

describe('eigene Bemerkungen', () => {
  it('Kommentar und Zeichen bleiben beim Speichern als PGN erhalten', () => {
    const t = AnalysisTree.fromMoves('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1', ['e2e4', 'e7e5', 'g1f3']);
    const e5 = t.root.children[0].children[0];
    e5.comments = ['Solide Antwort, mit Umlauten: äöü'];
    e5.nags = [5];
    t.root.comments = ['Trainingspartie'];
    const pgn = t.toPgn(new Map([['White', 'Sven']]));
    expect(pgn).toContain('{ Solide Antwort, mit Umlauten: äöü }');
    expect(pgn).toContain('$5');
    const back = AnalysisTree.fromPgn(pgn)[0].tree;
    const e5b = back.root.children[0].children[0];
    expect(e5b.comments.join(' ')).toBe('Solide Antwort, mit Umlauten: äöü');
    expect(e5b.nags).toEqual([5]);
    expect(back.root.comments).toEqual(['Trainingspartie']);
    const toks = notationTokens(back);
    expect(toks.some((x) => x.kind === 'move' && x.label === 'e5!?')).toBe(true);
  });
});
