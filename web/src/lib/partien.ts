/**
 * Gespeicherte Partien auf dem Server (api/partien.php).
 */
import { INITIAL_FEN } from 'chessops/fen';
import type { Openings } from './openings';
import type { AnalysisTree } from './tree';

/** sammlung = ganze PGN-Datei, z. B. ein Turnier (zuege = Anzahl der Partien) */
export type Art = 'spiel' | 'analyse' | 'import' | 'sammlung' | 'mensch';
export type Ergebnis = '1-0' | '0-1' | '1/2-1/2' | '*';

/** Stand einer laufenden Computerpartie, damit sie fortgesetzt werden kann. */
export interface SpielStand {
  startFen: string;
  moves: string[];
  playerColor: 'white' | 'black';
  level: number;
  time: string;
  /** Restzeiten in ms (0 = ohne Uhr) */
  clockWhite: number;
  clockBlack: number;
  /** Ende der Partie, falls vorbei */
  outcome?: { winner?: 'white' | 'black'; reason: string };
  /** Anzahl Halbzüge, die aus der Analyse übernommen wurden (Partie ab Stellung) */
  basePlies?: number;
  /** nur Mensch gegen Mensch am Gerät */
  weissName?: string;
  schwarzName?: string;
  drehen?: boolean;
}

export interface PartieKopf {
  id: number;
  art: Art;
  titel: string;
  weiss: string;
  schwarz: string;
  ergebnis: Ergebnis;
  eco: string;
  eroeffnung: string;
  datum: string | null;
  zuege: number;
  laufend: boolean;
  erstellt: string;
  geaendert: string;
}

export interface Partie extends PartieKopf {
  pgn: string;
  stand: SpielStand | null;
}

export interface Liste {
  partien: PartieKopf[];
  gesamt: number;
  seite: number;
  proSeite: number;
}

export interface Speicherdaten {
  id?: number;
  art: Art;
  titel: string;
  weiss: string;
  schwarz: string;
  ergebnis: Ergebnis;
  eco: string;
  eroeffnung: string;
  datum: string | null;
  zuege: number;
  laufend?: boolean;
  pgn: string;
  stand?: SpielStand | null;
}

const api = () => new URL('api/partien.php', document.baseURI);
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf"]')?.content ?? '';

export class ApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
  ) {
    super(message);
  }
}

async function answer<T>(r: Response): Promise<T> {
  let j: { error?: string } & T;
  try {
    j = await r.json();
  } catch {
    throw new ApiError(`Server antwortet mit ${r.status}`, r.status);
  }
  if (r.status === 401) throw new ApiError('Du bist abgemeldet. Bitte die Seite neu laden und wieder anmelden.', 401);
  if (!r.ok || j.error) throw new ApiError(j.error ?? `Server antwortet mit ${r.status}`, r.status);
  return j;
}

async function get<T>(params: Record<string, string | number | undefined>): Promise<T> {
  const url = api();
  for (const [k, v] of Object.entries(params)) if (v !== undefined && v !== '') url.searchParams.set(k, String(v));
  return answer<T>(await fetch(url, { credentials: 'same-origin', cache: 'no-store' }));
}

async function post<T>(body: Record<string, unknown>): Promise<T> {
  const r = await fetch(api(), {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
    body: JSON.stringify(body),
  });
  return answer<T>(r);
}

export const liste = (f: { q?: string; art?: string; ergebnis?: string; laufend?: boolean; seite?: number }) =>
  get<Liste>({
    aktion: 'liste',
    q: f.q,
    art: f.art,
    ergebnis: f.ergebnis,
    laufend: f.laufend ? 1 : undefined,
    seite: f.seite,
  });

export const laden = async (id: number) => (await get<{ partie: Partie }>({ aktion: 'laden', id })).partie;

export const speichern = (d: Speicherdaten) => post<{ id: number; partie: Partie }>({ aktion: 'speichern', ...d });

export const umbenennen = (id: number, titel: string) => post<{ ok: true }>({ aktion: 'umbenennen', id, titel });

export const loeschen = (ids: number[]) => post<{ geloescht: number }>({ aktion: 'loeschen', ids });

export const loeschenFilter = (filter: { q?: string; art?: string; ergebnis?: string; laufend?: boolean }) =>
  post<{ geloescht: number }>({ aktion: 'loeschen_filter', filter });

export const importieren = (partien: Speicherdaten[]) => post<{ importiert: number }>({ aktion: 'import', partien });

export function exportUrl(ids: number[] = []): string {
  const url = api();
  url.searchParams.set('aktion', 'export');
  if (ids.length) url.searchParams.set('ids', ids.join(','));
  return url.href;
}

// ---------- Metadaten aus PGN-Kopf und Baum ----------

const clean = (v: string | undefined) => (v && v !== '?' && !/^\?+$/.test(v) ? v.trim() : '');

/** PGN-Datum „2024.05.17“ (auch mit ??) als ISO-Datum oder null. */
export function isoDate(pgnDate: string | undefined): string | null {
  const m = /^(\d{4})\.(\d{2})\.(\d{2})$/.exec(pgnDate ?? '');
  return m ? `${m[1]}-${m[2]}-${m[3]}` : null;
}

export const pgnDate = (d = new Date()) =>
  `${d.getFullYear()}.${String(d.getMonth() + 1).padStart(2, '0')}.${String(d.getDate()).padStart(2, '0')}`;

export function resultOf(h: Map<string, string>): Ergebnis {
  const r = h.get('Result');
  return r === '1-0' || r === '0-1' || r === '1/2-1/2' ? r : '*';
}

/** Vorschlag für einen Titel: „Anna – Bernd“ oder „Analyse vom 06.12.2026“. */
export function suggestTitle(h: Map<string, string>, art: Art = 'analyse'): string {
  const w = clean(h.get('White'));
  const b = clean(h.get('Black'));
  if (w || b) return `${w || '?'} – ${b || '?'}`;
  const d = new Date();
  const de = `${String(d.getDate()).padStart(2, '0')}.${String(d.getMonth() + 1).padStart(2, '0')}.${d.getFullYear()}`;
  return (art === 'spiel' ? 'Partie vom ' : 'Analyse vom ') + de;
}

/** Speicherdaten aus Baum und Kopfzeilen (Eröffnung über die Hauptvariante). */
export function metaFromTree(
  tree: AnalysisTree,
  headers: Map<string, string>,
  openings: Openings | undefined,
): Pick<Speicherdaten, 'weiss' | 'schwarz' | 'ergebnis' | 'eco' | 'eroeffnung' | 'datum' | 'zuege'> {
  const fens = [tree.root.fen];
  let n = tree.root;
  while (n.children.length) {
    n = n.children[0];
    fens.push(n.fen);
  }
  const op = tree.root.fen === INITIAL_FEN && openings ? openings.forLine(fens) : undefined;
  const ecoHeader = clean(headers.get('ECO'));
  return {
    weiss: clean(headers.get('White')),
    schwarz: clean(headers.get('Black')),
    ergebnis: resultOf(headers),
    eco: op?.eco ?? (/^[A-E]\d\d$/.test(ecoHeader) ? ecoHeader : ''),
    eroeffnung: op?.name ?? clean(headers.get('Opening')),
    datum: isoDate(headers.get('Date')),
    zuege: Math.ceil((fens.length - 1) / 2),
  };
}

/** Speicherdaten für eine ganze PGN-Datei (Turnier) als ein Eintrag. */
export function sammlungDaten(pgn: string, headers: Map<string, string>[], fileName = ''): Speicherdaten {
  const events = [...new Set(headers.map((h) => clean(h.get('Event'))).filter(Boolean))];
  const dates = headers
    .map((h) => isoDate(h.get('Date')))
    .filter((d): d is string => !!d)
    .sort();
  const year = dates[0]?.slice(0, 4);
  const base = events.length === 1 ? events[0] : fileName.replace(/\.(pgn|txt)$/i, '') || 'PGN-Sammlung';
  return {
    art: 'sammlung',
    titel: year && !base.includes(year) ? `${base} ${year}` : base,
    weiss: '',
    schwarz: '',
    ergebnis: '*',
    eco: '',
    eroeffnung: '',
    datum: dates[0] ?? null,
    zuege: headers.length,
    pgn,
  };
}
