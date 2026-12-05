/**
 * Zugwahl der KI je nach Spielstärke.
 */
import { chessgroundDests } from 'chessops/compat';
import type { Engine, PvLine } from './engine';
import { scoreOf } from './engine';
import type { Game } from './game';
import type { Level } from './levels';

export interface AiOptions {
  level: Level;
  /** Restzeit der KI in ms (0 = ohne Uhr), begrenzt die Denkzeit */
  remainingMs: number;
  random?: () => number;
}

export async function chooseMove(engine: Engine, game: Game, o: AiOptions): Promise<string | undefined> {
  const rnd = o.random ?? Math.random;
  const { level } = o;
  const started = performance.now();
  const base = { fen: game.startFen, moves: game.uciMoves };

  let move: string | undefined;
  if (level.weak) {
    await engine.setOptions({ UCI_LimitStrength: false, 'Skill Level': 0, MultiPV: level.weak.multipv });
    const res = await engine.search({ ...base, depth: level.weak.depth });
    move = pickWeak(res.lines, level.weak.window, rnd) ?? res.bestmove;
    if (rnd() < level.weak.randomChance) move = randomLegal(game, rnd) ?? move;
    // Nicht blitzartig ziehen, das wirkt unnatürlich.
    const wait = 450 + rnd() * 500 - (performance.now() - started);
    if (wait > 0) await new Promise((r) => setTimeout(r, wait));
  } else {
    await engine.setOptions(
      level.uciElo
        ? { MultiPV: 1, 'Skill Level': 20, UCI_LimitStrength: true, UCI_Elo: level.uciElo }
        : { MultiPV: 1, 'Skill Level': 20, UCI_LimitStrength: false },
    );
    let movetime = level.movetime;
    if (o.remainingMs > 0) movetime = Math.max(100, Math.min(movetime, o.remainingMs / 25));
    const res = await engine.search({ ...base, movetime });
    move = res.bestmove;
  }
  return move;
}

/** Wählt zufällig unter den Kandidaten, die höchstens `window` Centipawns schlechter sind als der beste. */
export function pickWeak(lines: PvLine[], window: number, rnd: () => number): string | undefined {
  const cands = lines.filter((l) => l.pv.length > 0);
  if (!cands.length) return undefined;
  const best = Math.max(...cands.map(scoreOf));
  const ok = cands.filter((l) => best - scoreOf(l) <= window);
  // Bessere Züge etwas wahrscheinlicher
  const weights = ok.map((l) => 1 + (window - (best - scoreOf(l))) / window);
  let r = rnd() * weights.reduce((a, b) => a + b, 0);
  for (let i = 0; i < ok.length; i++) {
    r -= weights[i];
    if (r <= 0) return ok[i].pv[0];
  }
  return ok[0].pv[0];
}

export function randomLegal(game: Game, rnd: () => number): string | undefined {
  const all: string[] = [];
  for (const [from, tos] of chessgroundDests(game.pos)) {
    for (const to of tos) {
      const uci = from + to;
      if (game.parse(uci)) all.push(game.needsPromotion(from, to) ? uci + 'q' : uci);
    }
  }
  return all.length ? all[Math.floor(rnd() * all.length)] : undefined;
}
