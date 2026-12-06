/** Abfrage der Zugstatistik (api/explorer.php) mit Zwischenspeicher im Browser. */

export type Source = 'meister' | 'online';

export interface ExplorerMove {
  uci: string;
  white: number;
  draws: number;
  black: number;
  elo: number;
}

export interface ExplorerResult {
  moves: ExplorerMove[];
  total: number;
  /** Datenstand oder null, wenn noch keine Daten eingespielt sind */
  daten: string | null;
}

const cache = new Map<string, ExplorerResult>();

export async function fetchMoves(fen: string, source: Source, signal?: AbortSignal): Promise<ExplorerResult> {
  const key = `${source}|${fen.split(' ').slice(0, 4).join(' ')}`;
  const hit = cache.get(key);
  if (hit) return hit;
  const url = new URL('api/explorer.php', document.baseURI);
  url.searchParams.set('fen', fen.split(' ').slice(0, 4).join(' '));
  url.searchParams.set('quelle', source);
  const r = await fetch(url, { signal, credentials: 'same-origin' });
  if (r.status === 401) throw new Error('Du bist abgemeldet. Bitte die Seite neu laden und wieder anmelden.');
  if (!r.ok) throw new Error(`Server antwortet mit ${r.status}`);
  const j = (await r.json()) as ExplorerResult;
  if (cache.size > 500) cache.clear();
  cache.set(key, j);
  return j;
}

export const games = (m: ExplorerMove): number => m.white + m.draws + m.black;

/** Prozentwerte (gerundet, Summe 100) für Weiß/Remis/Schwarz. */
export function percentages(m: { white: number; draws: number; black: number }): [number, number, number] {
  const n = m.white + m.draws + m.black;
  if (!n) return [0, 0, 0];
  const w = Math.round((100 * m.white) / n);
  const b = Math.round((100 * m.black) / n);
  return [w, Math.max(0, 100 - w - b), b];
}

export const formatCount = (n: number): string => n.toLocaleString('de-DE');
