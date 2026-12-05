/**
 * Dünne Hülle um Stockfish im Web Worker (UCI über postMessage).
 * Suchen laufen nacheinander; stop() bricht die aktuelle Suche ab.
 */

export interface PvLine {
  multipv: number;
  depth: number;
  /** Bewertung in Centipawns aus Sicht der Seite am Zug */
  cp?: number;
  /** Matt in n Zügen (negativ: wird mattgesetzt) aus Sicht der Seite am Zug */
  mate?: number;
  pv: string[];
}

export interface SearchParams {
  fen: string;
  moves?: string[];
  movetime?: number;
  depth?: number;
  multipv?: number;
}

export interface SearchResult {
  bestmove: string | undefined;
  lines: PvLine[];
}

type Listener = (line: string) => void;

export class Engine {
  private worker: Worker;
  private listeners = new Set<Listener>();
  private queue: Promise<unknown> = Promise.resolve();
  private options = new Map<string, string>();
  readonly ready: Promise<void>;

  constructor(url: string, onError?: (msg: string) => void) {
    this.worker = new Worker(url);
    this.worker.onerror = (e: ErrorEvent) => {
      e.preventDefault();
      onError?.(e.message || 'Die Schach-Engine konnte nicht geladen werden.');
    };
    this.worker.onmessage = (e: MessageEvent) => {
      const text = String(e.data);
      for (const line of text.split('\n')) {
        if (line) for (const l of [...this.listeners]) l(line);
      }
    };
    this.ready = this.handshake();
  }

  private send(cmd: string): void {
    this.worker.postMessage(cmd);
  }

  private waitFor(pred: (line: string) => boolean, onLine?: Listener): Promise<string> {
    return new Promise((resolve) => {
      const l: Listener = (line) => {
        onLine?.(line);
        if (pred(line)) {
          this.listeners.delete(l);
          resolve(line);
        }
      };
      this.listeners.add(l);
    });
  }

  private async handshake(): Promise<void> {
    const ok = this.waitFor((l) => l === 'uciok');
    this.send('uci');
    await ok;
    await this.isReady();
  }

  private async isReady(): Promise<void> {
    const ok = this.waitFor((l) => l === 'readyok');
    this.send('isready');
    await ok;
  }

  /** Setzt UCI-Optionen; nur geänderte Werte werden gesendet. */
  setOptions(opts: Record<string, string | number | boolean>): Promise<void> {
    return this.enqueue(async () => {
      await this.ready;
      let changed = false;
      for (const [k, v] of Object.entries(opts)) {
        const val = String(v);
        if (this.options.get(k) !== val) {
          this.send(`setoption name ${k} value ${val}`);
          this.options.set(k, val);
          changed = true;
        }
      }
      if (changed) await this.isReady();
    });
  }

  newGame(): Promise<void> {
    return this.enqueue(async () => {
      await this.ready;
      this.send('ucinewgame');
      await this.isReady();
    });
  }

  search(p: SearchParams, onInfo?: (lines: PvLine[]) => void): Promise<SearchResult> {
    return this.enqueue(async () => {
      await this.ready;
      const lines: PvLine[] = [];
      const moves = p.moves?.length ? ` moves ${p.moves.join(' ')}` : '';
      this.send(`position fen ${p.fen}${moves}`);
      const limit = p.depth !== undefined ? `depth ${p.depth}` : `movetime ${p.movetime ?? 1000}`;
      const done = this.waitFor(
        (l) => l.startsWith('bestmove'),
        (l) => {
          const info = parseInfo(l);
          if (info) {
            lines[info.multipv - 1] = info;
            onInfo?.(lines.filter(Boolean));
          }
        },
      );
      this.send(`go ${limit}`);
      const best = (await done).split(' ')[1];
      return { bestmove: best && best !== '(none)' ? best : undefined, lines: lines.filter(Boolean) };
    });
  }

  /** Bricht die laufende Suche ab (sie liefert dann sofort ihr bestes Ergebnis). */
  stop(): void {
    this.send('stop');
  }

  terminate(): void {
    this.worker.terminate();
    this.listeners.clear();
  }

  private enqueue<T>(fn: () => Promise<T>): Promise<T> {
    const run = this.queue.then(fn, fn);
    this.queue = run.catch(() => undefined);
    return run;
  }
}

export const parseInfo = (line: string): PvLine | undefined => {
  if (!line.startsWith('info ') || !line.includes(' pv ')) return undefined;
  const tok = line.split(' ');
  const get = (name: string) => {
    const i = tok.indexOf(name);
    return i >= 0 ? tok[i + 1] : undefined;
  };
  const scoreIdx = tok.indexOf('score');
  if (scoreIdx < 0) return undefined;
  const kind = tok[scoreIdx + 1];
  const val = Number(tok[scoreIdx + 2]);
  const pvIdx = tok.indexOf('pv');
  return {
    multipv: Number(get('multipv') ?? 1),
    depth: Number(get('depth') ?? 0),
    cp: kind === 'cp' ? val : undefined,
    mate: kind === 'mate' ? val : undefined,
    pv: tok.slice(pvIdx + 1),
  };
};

/** Bewertung in Centipawns zum Vergleichen (Matt = sehr groß). */
export const scoreOf = (l: PvLine): number =>
  l.mate !== undefined ? (l.mate > 0 ? 100000 - l.mate : -100000 - l.mate) : (l.cp ?? 0);
