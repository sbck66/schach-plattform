/**
 * Analysebaum: Partie mit Nebenvarianten, Kommentaren und NAGs.
 * Wird aus PGN gelesen, aus einer gespielten Partie erzeugt und kann als PGN exportiert werden.
 */
import { Chess, castlingSide, normalizeMove } from 'chessops/chess';
import { makeFen, parseFen, INITIAL_FEN } from 'chessops/fen';
import { makeSan, parseSan } from 'chessops/san';
import { makeSquare, parseUci, kingCastlesTo } from 'chessops/util';
import {
  ChildNode,
  defaultGame,
  makePgn,
  parsePgn,
  startingPosition,
  type Game as PgnGame,
  type Node as PgnNode,
  type PgnNodeData,
} from 'chessops/pgn';
import type { NormalMove } from 'chessops/types';

export interface TreeNode {
  id: number;
  /** Halbzugnummer seit Partiebeginn (Wurzel: 0 bei Weiß am Zug in Zug 1) */
  ply: number;
  san?: string;
  /** Standard-UCI (Rochade als e1g1) */
  uci?: string;
  from?: string;
  to?: string;
  fen: string;
  check: boolean;
  comments: string[];
  nags: number[];
  children: TreeNode[];
  parent?: TreeNode;
}

export interface LoadedGame {
  tree: AnalysisTree;
  headers: Map<string, string>;
  /** Hinweise, z. B. bei einem ungültigen Zug in der PGN */
  warnings: string[];
}

export class AnalysisTree {
  readonly root: TreeNode;
  private nextId = 1;
  private byId = new Map<number, TreeNode>();

  constructor(startFen: string = INITIAL_FEN) {
    const pos = positionFromFen(startFen);
    const fen = makeFen(pos.toSetup());
    const ply = (pos.fullmoves - 1) * 2 + (pos.turn === 'black' ? 1 : 0);
    this.root = { id: 0, ply, fen, check: pos.isCheck(), comments: [], nags: [], children: [] };
    this.byId.set(0, this.root);
  }

  get startFen(): string {
    return this.root.fen;
  }

  node(id: number): TreeNode | undefined {
    return this.byId.get(id);
  }

  /**
   * Spielt einen Zug ab `node`. Existiert er schon (Haupt- oder Nebenvariante), wird dieser Knoten
   * zurückgegeben, sonst eine neue Variante angehängt. undefined bei illegalem Zug.
   */
  /** Bringt einen Zug in die Form von chessops (Rochade als König schlägt Turm); undefined, wenn er nicht legal ist. */
  static normalize(pos: Chess, m: NormalMove): NormalMove | undefined {
    const move = normalizeMove(pos, m) as NormalMove;
    return pos.isLegal(move) ? move : undefined;
  }

  addMove(node: TreeNode, uci: string): TreeNode | undefined {
    const pos = positionFromFen(node.fen);
    const m = parseUci(uci);
    if (!m || !('from' in m)) return undefined;
    const move = normalizeMove(pos, m) as NormalMove;
    if (!pos.isLegal(move)) return undefined;
    const std = standardUci(pos, move);
    const existing = node.children.find((c) => c.uci === std);
    if (existing) return existing;
    return this.attach(node, pos, move);
  }

  private attach(node: TreeNode, pos: Chess, move: NormalMove, comments: string[] = [], nags: number[] = []): TreeNode {
    const san = makeSan(pos, move);
    const uci = standardUci(pos, move);
    const next = pos.clone();
    next.play(move);
    const child: TreeNode = {
      id: this.nextId++,
      ply: node.ply + 1,
      san,
      uci,
      from: uci.slice(0, 2),
      to: uci.slice(2, 4),
      fen: makeFen(next.toSetup()),
      check: next.isCheck(),
      comments,
      nags,
      children: [],
      parent: node,
    };
    node.children.push(child);
    this.byId.set(child.id, child);
    return child;
  }

  /** Weg von der Wurzel (ausschließlich) bis zum Knoten (einschließlich). */
  path(node: TreeNode): TreeNode[] {
    const out: TreeNode[] = [];
    for (let n: TreeNode | undefined = node; n && n.parent; n = n.parent) out.push(n);
    return out.reverse();
  }

  /** Letzter Knoten der Hauptfortsetzung ab `node`. */
  lineEnd(node: TreeNode): TreeNode {
    let n = node;
    while (n.children.length) n = n.children[0];
    return n;
  }

  mainline(): TreeNode[] {
    const out: TreeNode[] = [];
    for (let n = this.root.children[0]; n; n = n.children[0]) out.push(n);
    return out;
  }

  isMainline(node: TreeNode): boolean {
    for (let n = node; n.parent; n = n.parent) if (n.parent.children[0] !== n) return false;
    return true;
  }

  /** Macht die Variante, in der `node` liegt, eine Stufe wichtiger. */
  promote(node: TreeNode): void {
    for (let n = node; n.parent; n = n.parent) {
      const sib = n.parent.children;
      const i = sib.indexOf(n);
      if (i > 0) {
        sib.splice(i, 1);
        sib.unshift(n);
        return;
      }
    }
  }

  /** Löscht `node` samt allen Folgezügen. Gibt den Elternknoten zurück. */
  remove(node: TreeNode): TreeNode | undefined {
    const p = node.parent;
    if (!p) return undefined;
    p.children = p.children.filter((c) => c !== node);
    const stack = [node];
    while (stack.length) {
      const n = stack.pop()!;
      this.byId.delete(n.id);
      stack.push(...n.children);
    }
    return p;
  }

  /** Export als PGN inklusive Varianten, Kommentaren und NAGs. */
  toPgn(headers: Map<string, string> = new Map()): string {
    const g: PgnGame<PgnNodeData> = defaultGame(() => new Map(headers));
    if (this.root.fen !== INITIAL_FEN) {
      g.headers.set('SetUp', '1');
      g.headers.set('FEN', this.root.fen);
    }
    if (this.root.comments.length) g.comments = [...this.root.comments];
    const copy = (src: TreeNode, dst: PgnNode<PgnNodeData>) => {
      for (const c of src.children) {
        const child = new ChildNode<PgnNodeData>({ san: c.san!, comments: c.comments.length ? [...c.comments] : undefined, nags: c.nags.length ? [...c.nags] : undefined });
        dst.children.push(child);
        copy(c, child);
      }
    };
    copy(this.root, g.moves);
    return makePgn(g);
  }

  /** Baum aus einer gespielten Partie (Liste von UCI-Zügen). */
  static fromMoves(startFen: string, ucis: string[]): AnalysisTree {
    const t = new AnalysisTree(startFen);
    let n = t.root;
    for (const u of ucis) {
      const c = t.addMove(n, u);
      if (!c) break;
      n = c;
    }
    return t;
  }

  /** Liest alle Partien einer PGN-Datei und baut sofort alle Bäume (für kleine Dateien und Tests). */
  static fromPgn(text: string): LoadedGame[] {
    return parsePgnGames(text).map((g) => AnalysisTree.fromPgnGame(g));
  }

  /** Baut den Baum einer einzelnen, bereits gelesenen PGN-Partie. */
  static fromPgnGame(g: PgnGame<PgnNodeData>): LoadedGame {
    const warnings: string[] = [];
    const start = startingPosition(g.headers);
    let tree: AnalysisTree;
    if (start.isErr) {
      warnings.push('Die Startstellung (FEN) in der PGN ist ungültig; es wird die Grundstellung verwendet.');
      tree = new AnalysisTree();
    } else {
      tree = new AnalysisTree(makeFen(start.value.toSetup()));
    }
    if (g.comments?.length) tree.root.comments.push(...g.comments);
    const rec = (src: PgnNode<PgnNodeData>, dst: TreeNode) => {
      for (const c of src.children) {
        const pos = positionFromFen(dst.fen);
        const move = parseSan(pos, c.data.san) as NormalMove | undefined;
        if (!move) {
          const no = Math.ceil((dst.ply + 1) / 2);
          warnings.push(`Ungültiger Zug „${c.data.san}“ bei Zug ${no}; die Variante wird dort abgeschnitten.`);
          continue;
        }
        const child = tree.attach(dst, pos, move, c.data.comments ?? [], c.data.nags ?? []);
        if (c.data.startingComments?.length) child.comments.unshift(...c.data.startingComments);
        rec(c, child);
      }
    };
    rec(g.moves, tree.root);
    return { tree, headers: g.headers, warnings };
  }
}

export type RawPgnGame = PgnGame<PgnNodeData>;

/** Liest PGN-Text in Rohpartien (ohne Bäume zu bauen). Leere Einträge werden übersprungen. */
export function parsePgnGames(text: string): RawPgnGame[] {
  const games = parsePgn(text);
  return games.filter((g) => g.moves.children.length > 0 || g.headers.has('FEN') || games.length === 1);
}

/** Kurzbeschreibung einer Partie für Auswahllisten: „Anna – Bernd (Turnier, 2024) 1-0“. */
export function gameTitle(h: Map<string, string>, index: number): string {
  const clean = (v: string | undefined) => (v && v !== '?' && !/^\?+$/.test(v) ? v : undefined);
  const w = clean(h.get('White')) ?? 'Weiß';
  const b = clean(h.get('Black')) ?? 'Schwarz';
  const year = h.get('Date')?.slice(0, 4);
  const extra = [clean(h.get('Event')), year && /^\d{4}$/.test(year) ? year : undefined].filter(Boolean).join(', ');
  const res = clean(h.get('Result')) && h.get('Result') !== '*' ? ' ' + h.get('Result') : '';
  return `${index + 1}. ${w} – ${b}${extra ? ` (${extra})` : ''}${res}`;
}

export function positionFromFen(fen: string): Chess {
  return Chess.fromSetup(parseFen(fen).unwrap()).unwrap();
}

/** Prüft eine FEN und gibt eine deutsche Fehlermeldung zurück (oder undefined). */
export function validateFen(fen: string): string | undefined {
  const setup = parseFen(fen.trim());
  if (setup.isErr) return 'Die FEN ist nicht lesbar.';
  const pos = Chess.fromSetup(setup.value);
  if (pos.isErr) return 'Diese Stellung ist nicht erlaubt (z. B. fehlender König oder unmögliches Schach).';
  return undefined;
}

function standardUci(pos: Chess, move: NormalMove): string {
  const side = castlingSide(pos, move);
  const to = side ? kingCastlesTo(pos.turn, side) : move.to;
  const promo = move.promotion ? { queen: 'q', rook: 'r', bishop: 'b', knight: 'n', king: 'k', pawn: '' }[move.promotion] : '';
  return makeSquare(move.from) + makeSquare(to) + promo;
}

export const NAG_SYMBOLS: Record<number, string> = {
  1: '!',
  2: '?',
  3: '!!',
  4: '??',
  5: '!?',
  6: '?!',
  10: '=',
  13: '∞',
  14: '⩲',
  15: '⩱',
  16: '±',
  17: '∓',
  18: '+−',
  19: '−+',
};

export type Token =
  | { kind: 'move'; node: TreeNode; label: string; number?: string; depth: number }
  | { kind: 'comment'; text: string; depth: number }
  | { kind: 'open'; depth: number }
  | { kind: 'close'; depth: number };

/**
 * Wandelt den Baum in eine flache Tokenliste für die Notation:
 * Hauptzüge, danach Nebenvarianten in Klammern, Kommentare dazwischen.
 */
export function notationTokens(tree: AnalysisTree, sanFormat: (san: string) => string = (s) => s): Token[] {
  const out: Token[] = [];
  if (tree.root.comments.length) out.push({ kind: 'comment', text: tree.root.comments.join(' '), depth: 0 });
  const line = (start: TreeNode | undefined, depth: number) => {
    let n = start;
    let needNumber = true;
    while (n) {
      const white = n.ply % 2 === 1;
      const no = Math.ceil(n.ply / 2);
      const nag = n.nags.map((x) => NAG_SYMBOLS[x] ?? '').join('');
      out.push({
        kind: 'move',
        node: n,
        label: sanFormat(n.san!) + nag,
        number: white ? `${no}.` : needNumber ? `${no}…` : undefined,
        depth,
      });
      needNumber = false;
      if (n.comments.length) {
        out.push({ kind: 'comment', text: n.comments.join(' '), depth });
        needNumber = true;
      }
      const p = n.parent!;
      if (p.children[0] === n && p.children.length > 1) {
        for (const v of p.children.slice(1)) {
          out.push({ kind: 'open', depth: depth + 1 });
          line(v, depth + 1);
          out.push({ kind: 'close', depth: depth + 1 });
        }
        needNumber = true;
      }
      n = n.children[0];
    }
  };
  line(tree.root.children[0], 0);
  return out;
}

/** Deutsche Figurenbuchstaben in englische umwandeln und 0-0 als Rochade erkennen. */
export function normalizeGermanPgn(text: string): string {
  text = text.replace(/\{[^}]*\}|\[[^\]]*\]|\b0-0-0\b|\b0-0\b/g, (m) => (m === '0-0-0' ? 'O-O-O' : m === '0-0' ? 'O-O' : m));
  if (/\b[KDTLS][a-h]?[1-8]?x?[a-h][1-8]/.test(text) && !/\b[QRBN][a-h]?[1-8]?x?[a-h][1-8]/.test(text)) {
    return text.replace(/\{[^}]*\}|\[[^\]]*\]|\b([KDTLS])(?=[a-h1-8x])/g, (m, p) => (p ? ({ K: 'K', D: 'Q', T: 'R', L: 'B', S: 'N' } as Record<string, string>)[p] : m));
  }
  return text;
}

/** Liest eine PGN-Datei als Text (UTF-8, sonst Windows-Zeichensatz). */
export async function readPgnFile(file: Blob): Promise<string> {
  const buf = await file.arrayBuffer();
  try {
    return new TextDecoder('utf-8', { fatal: true }).decode(buf);
  } catch {
    return new TextDecoder('windows-1252').decode(buf);
  }
}
