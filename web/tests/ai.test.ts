import { describe, expect, it } from 'vitest';
import { pickWeak, randomLegal } from '../src/lib/ai';
import { parseInfo } from '../src/lib/engine';
import { Game } from '../src/lib/game';
import { Clock, formatClock } from '../src/lib/clock';

describe('parseInfo', () => {
  it('liest Bewertung und Hauptvariante', () => {
    const l = parseInfo('info depth 12 seldepth 15 multipv 2 score cp -35 nodes 1 nps 1 time 5 pv e7e5 g1f3 b8c6');
    expect(l).toEqual({ multipv: 2, depth: 12, cp: -35, mate: undefined, pv: ['e7e5', 'g1f3', 'b8c6'] });
    expect(parseInfo('info depth 5 score mate 3 pv a1a8')?.mate).toBe(3);
    expect(parseInfo('info string hallo')).toBeUndefined();
  });
});

describe('pickWeak', () => {
  const lines = [
    { multipv: 1, depth: 4, cp: 50, pv: ['e2e4'] },
    { multipv: 2, depth: 4, cp: 0, pv: ['d2d4'] },
    { multipv: 3, depth: 4, cp: -500, pv: ['g2g4'] },
  ];
  it('wählt nur Züge im Fenster', () => {
    const seen = new Set<string>();
    for (let i = 0; i < 50; i++) seen.add(pickWeak(lines, 100, () => i / 50)!);
    expect([...seen].sort()).toEqual(['d2d4', 'e2e4']);
  });
});

describe('randomLegal', () => {
  it('liefert legale Züge', () => {
    const g = new Game();
    for (let i = 0; i < 20; i++) expect(g.parse(randomLegal(g, Math.random)!)).toBeDefined();
  });
});

describe('Clock', () => {
  it('bucht Zeit ab und schreibt Inkrement gut', () => {
    const c = new Clock(60000, 2000);
    c.start('white', 0);
    c.press('white', 5000);
    expect(c.white).toBe(57000);
    expect(c.running).toBe('black');
    expect(c.flagged(70000)).toBe('black');
    expect(formatClock(57000)).toBe('0:57');
    expect(formatClock(9400)).toBe('0:09.4');
    expect(formatClock(90 * 60000)).toBe('1:30:00');
  });
});

import { formatEval, whiteWinShare } from '../src/lib/analyzer';
describe('Bewertung', () => {
  it('formatiert deutsch', () => {
    expect(formatEval({ cp: 35 })).toBe('+0,35');
    expect(formatEval({ cp: -120 })).toBe('−1,20');
    expect(formatEval({ cp: 0 })).toBe('0,00');
    expect(formatEval({ mate: 3 })).toBe('#3');
    expect(formatEval({ mate: -2 })).toBe('#−2');
  });
  it('Gewinnanteil', () => {
    expect(whiteWinShare({ cp: 0 })).toBeCloseTo(0.5);
    expect(whiteWinShare({ cp: 300 })).toBeGreaterThan(0.7);
    expect(whiteWinShare({ mate: -1 })).toBe(0);
  });
});
