/**
 * Partie-Modell auf Basis von chessops: Zughistorie, Notation und alle Remis-Regeln.
 */
import { Chess, normalizeMove, castlingSide } from 'chessops/chess';
import { makeFen, parseFen, INITIAL_FEN } from 'chessops/fen';
import { makeSan } from 'chessops/san';
import { makeSquare, parseUci, opposite, kingCastlesTo } from 'chessops/util';
import type { Color, NormalMove, Role, SquareName } from 'chessops/types';

export type EndReason =
  | 'checkmate'
  | 'stalemate'
  | 'insufficient'
  | 'threefold'
  | 'fiftyMoves'
  | 'timeout'
  | 'timeoutVsInsufficient'
  | 'resign'
  | 'agreement';

export interface Outcome {
  winner?: Color;
  reason: EndReason;
}

export interface Ply {
  /** Zug in Standard-UCI (Rochade als e1g1), so wie Engines ihn erwarten. */
  uci: string;
  san: string;
  /** Felder für die Hervorhebung des letzten Zugs. */
  from: SquareName;
  to: SquareName;
  fenAfter: string;
  capture: boolean;
  check: boolean;
}

/** Teil der FEN, der für Stellungswiederholung zählt (ohne Zugzähler). */
export const repetitionKey = (fen: string): string => fen.split(' ').slice(0, 4).join(' ');

export class Game {
  readonly startFen: string;
  private positions: Chess[];
  readonly plies: Ply[] = [];
  outcome: Outcome | undefined;

  constructor(startFen: string = INITIAL_FEN) {
    this.startFen = startFen;
    this.positions = [Chess.fromSetup(parseFen(startFen).unwrap()).unwrap()];
  }

  get pos(): Chess {
    return this.positions[this.positions.length - 1];
  }

  get fen(): string {
    return makeFen(this.pos.toSetup());
  }

  get turn(): Color {
    return this.pos.turn;
  }

  get isOver(): boolean {
    return this.outcome !== undefined;
  }

  get lastPly(): Ply | undefined {
    return this.plies[this.plies.length - 1];
  }

  /** Alle Züge als Standard-UCI, z. B. für "position fen … moves …". */
  get uciMoves(): string[] {
    return this.plies.map((p) => p.uci);
  }

  /** Prüft einen Zug (UCI, Rochade als e1g1 oder e1h1) und gibt den normalisierten Zug zurück. */
  parse(uci: string): NormalMove | undefined {
    const m = parseUci(uci);
    if (!m || !('from' in m)) return undefined;
    const move = normalizeMove(this.pos, m) as NormalMove;
    return this.pos.isLegal(move) ? move : undefined;
  }

  /** Braucht der Zug von→nach eine Umwandlung? */
  needsPromotion(from: string, to: string): boolean {
    const m = parseUci(from + to);
    if (!m || !('from' in m)) return false;
    const piece = this.pos.board.get(m.from);
    const rank = to[1];
    return piece?.role === 'pawn' && (rank === '8' || rank === '1');
  }

  /** Spielt einen Zug. Gibt den neuen Halbzug zurück oder undefined, wenn er illegal ist. */
  play(uci: string): Ply | undefined {
    if (this.isOver) return undefined;
    const move = this.parse(uci);
    if (!move) return undefined;
    const pos = this.pos;
    const side = castlingSide(pos, move);
    const toSq = side ? kingCastlesTo(pos.turn, side) : move.to;
    const capture = pos.board.occupied.has(move.to) && !side || (pos.board.get(move.from)?.role === 'pawn' && pos.epSquare === move.to);
    const san = makeSan(pos, move);
    const next = pos.clone();
    next.play(move);
    const ply: Ply = {
      uci: makeSquare(move.from) + makeSquare(toSq) + (move.promotion ? roleChar(move.promotion) : ''),
      san,
      from: makeSquare(move.from),
      to: makeSquare(toSq),
      fenAfter: makeFen(next.toSetup()),
      capture,
      check: next.isCheck(),
    };
    this.positions.push(next);
    this.plies.push(ply);
    this.outcome = this.detectOutcome();
    return ply;
  }

  /** Nimmt die letzten n Halbzüge zurück. */
  undo(n = 1): void {
    for (let i = 0; i < n && this.plies.length > 0; i++) {
      this.positions.pop();
      this.plies.pop();
    }
    this.outcome = undefined;
  }

  resign(color: Color): void {
    if (!this.isOver) this.outcome = { winner: opposite(color), reason: 'resign' };
  }

  /** Remis nach Vereinbarung */
  agree(): void {
    if (!this.isOver) this.outcome = { reason: 'agreement' };
  }

  /** Zeit abgelaufen: Verlust, außer der Gegner kann gar nicht mehr mattsetzen (FIDE 6.9). */
  flag(color: Color): void {
    if (this.isOver) return;
    const winner = opposite(color);
    this.outcome = this.pos.hasInsufficientMaterial(winner)
      ? { reason: 'timeoutVsInsufficient' }
      : { winner, reason: 'timeout' };
  }

  private detectOutcome(): Outcome | undefined {
    const pos = this.pos;
    if (pos.isCheckmate()) return { winner: opposite(pos.turn), reason: 'checkmate' };
    if (pos.isStalemate()) return { reason: 'stalemate' };
    if (pos.isInsufficientMaterial()) return { reason: 'insufficient' };
    if (pos.halfmoves >= 100) return { reason: 'fiftyMoves' };
    const key = repetitionKey(this.fen);
    let count = 0;
    for (const p of this.positions) {
      if (repetitionKey(makeFen(p.toSetup())) === key) count++;
    }
    if (count >= 3) return { reason: 'threefold' };
    return undefined;
  }

  /** Notation als Zeilen: [[1, "e4", "e5"], [2, "Sf3", undefined]] (deutsche Figurenbuchstaben). */
  moveRows(): [number, string, string | undefined][] {
    const rows: [number, string, string | undefined][] = [];
    const startsBlack = this.startFen.split(' ')[1] === 'b';
    const startNo = Number(this.startFen.split(' ')[5] ?? 1);
    let i = 0;
    if (startsBlack && this.plies.length) {
      rows.push([startNo, '…', germanSan(this.plies[0].san)]);
      i = 1;
    }
    for (; i < this.plies.length; i += 2) {
      const no = startNo + Math.floor((i + (startsBlack ? 1 : 0)) / 2);
      rows.push([no, germanSan(this.plies[i].san), this.plies[i + 1] ? germanSan(this.plies[i + 1].san) : undefined]);
    }
    return rows;
  }
}

const roleChar = (r: Role): string => ({ queen: 'q', rook: 'r', bishop: 'b', knight: 'n', king: 'k', pawn: 'p' })[r];

/** Englische SAN in deutsche Figurenbuchstaben (K D T L S). */
export const germanSan = (san: string): string =>
  san.replace(/[QRBN]/g, (c) => ({ Q: 'D', R: 'T', B: 'L', N: 'S' })[c as 'Q' | 'R' | 'B' | 'N']);

export const outcomeText = (o: Outcome): string => {
  const who = o.winner === 'white' ? 'Weiß gewinnt' : o.winner === 'black' ? 'Schwarz gewinnt' : 'Remis';
  const why: Record<EndReason, string> = {
    checkmate: 'durch Schachmatt',
    stalemate: 'durch Patt',
    insufficient: 'wegen ungenügenden Materials',
    threefold: 'durch dreifache Stellungswiederholung',
    fiftyMoves: 'nach der 50-Züge-Regel',
    timeout: 'durch Zeitüberschreitung',
    timeoutVsInsufficient: 'Zeit abgelaufen, aber der Gegner kann nicht mehr mattsetzen',
    resign: 'durch Aufgabe',
    agreement: 'nach Vereinbarung',
  };
  return `${who} – ${why[o.reason]}`;
};
