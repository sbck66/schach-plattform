/**
 * Mensch gegen Mensch online (api/duell.php): Einladungslink und Fernschach.
 * Der Betreiber spricht die Partie über ihre id an (angemeldet, CSRF),
 * der Gast nur über das geheime Token aus dem Link.
 */
import { ApiError, pgnDate } from './partien';
import { AnalysisTree } from './tree';

export type Modus = 'ohne' | 'uhr' | 'fern';
export type Farbe = 'w' | 'b';

export interface Duell {
  /** nur für den Betreiber */
  id: number | null;
  meineFarbe: Farbe;
  weiss: string;
  schwarz: string;
  gastBeigetreten: boolean;
  startFen: string;
  zuege: string[];
  amZug: Farbe;
  status: 'laeuft' | 'beendet';
  ergebnis: '' | '1-0' | '0-1' | '1/2-1/2' | '*';
  grund: string;
  grundText: string;
  modus: Modus;
  minuten: number;
  inkrement: number;
  tage: number;
  /** Restzeit in ms zum Zeitpunkt serverZeit */
  uhrWeiss: number;
  uhrSchwarz: number;
  uhrLaeuft: Farbe | null;
  /** Fernschach: Zeitpunkt (ms), bis zu dem der Zug fällig ist */
  frist: number | null;
  /** Farbe, die Remis angeboten hat ('' = keine) */
  remis: '' | Farbe;
  version: number;
  serverZeit: number;
  geaendert: string;
  link?: string;
  gastEmail?: boolean;
  partieId?: number | null;
}

/** Einstellungen für eine Partie am selben Gerät */
export interface LokalSetup {
  weiss: string;
  schwarz: string;
  time: string;
  drehen: boolean;
}

export const TAGE = [1, 2, 3, 5, 7, 14];

const api = () => new URL('api/duell.php', document.baseURI);
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf"]')?.content ?? '';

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

/** Zugang zu einer Partie: als Betreiber (id) oder als Gast (token). */
export type Zugang = { id: number } | { token: string };

export async function stand(z: Zugang): Promise<Duell> {
  const url = api();
  if ('id' in z) url.searchParams.set('id', String(z.id));
  else url.searchParams.set('t', z.token);
  return (await answer<{ partie: Duell }>(await fetch(url, { credentials: 'same-origin', cache: 'no-store' }))).partie;
}

async function post<T>(body: Record<string, unknown>): Promise<T> {
  const gast = 't' in body;
  const r = await fetch(api(), {
    method: 'POST',
    credentials: 'same-origin',
    headers: gast ? { 'Content-Type': 'application/json' } : { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
    body: JSON.stringify(body),
  });
  return answer<T>(r);
}

/** Aktion auf einer Partie (ziehen, aufgeben, remis, beitreten, abbrechen). */
export async function aktion(z: Zugang, aktion: string, daten: Record<string, unknown> = {}): Promise<Duell> {
  const key = 'id' in z ? { id: z.id } : { t: z.token };
  return (await post<{ partie: Duell }>({ aktion, ...key, ...daten })).partie;
}

export const liste = async () =>
  (await answer<{ partien: Duell[] }>(await fetch(api() + '?aktion=liste', { credentials: 'same-origin', cache: 'no-store' })))
    .partien;

export const erstellen = async (d: { farbe: 'w' | 'b' | 'zufall'; modus: Modus; minuten?: number; inkrement?: number; tage?: number }) =>
  (await post<{ partie: Duell }>({ aktion: 'erstellen', ...d })).partie;

export const loeschen = (id: number) => post<{ ok: true }>({ aktion: 'loeschen', id });

export const verknuepfen = (id: number, partieId: number) => post<{ ok: true }>({ aktion: 'verknuepfen', id, partie_id: partieId });

export const farbeName = (f: Farbe) => (f === 'w' ? 'Weiß' : 'Schwarz');

export function modusText(d: Pick<Duell, 'modus' | 'minuten' | 'inkrement' | 'tage'>): string {
  if (d.modus === 'uhr') return `${d.minuten} + ${d.inkrement}`;
  if (d.modus === 'fern') return `Fernschach, ${d.tage} ${d.tage === 1 ? 'Tag' : 'Tage'} pro Zug`;
  return 'ohne Uhr';
}

/** Restzeit bis zur Frist, z. B. „2 Tage 4 Std.“ oder „35 Min.“. */
export function fristText(ms: number): string {
  if (ms <= 0) return 'abgelaufen';
  const min = Math.floor(ms / 60000);
  const h = Math.floor(min / 60);
  const d = Math.floor(h / 24);
  if (d > 0) return `${d} ${d === 1 ? 'Tag' : 'Tage'} ${h % 24} Std.`;
  if (h > 0) return `${h} Std. ${min % 60} Min.`;
  return `${Math.max(1, min)} Min.`;
}

export const ergebnisVon = (d: Duell): '1-0' | '0-1' | '1/2-1/2' | '*' =>
  d.ergebnis === '1-0' || d.ergebnis === '0-1' || d.ergebnis === '1/2-1/2' ? d.ergebnis : '*';

/** PGN-Kopfzeilen einer Online-Partie. */
export function duellHeaders(d: Duell): Map<string, string> {
  const h = new Map<string, string>([
    ['Event', d.modus === 'fern' ? 'Fernschachpartie' : 'Partie Mensch gegen Mensch'],
    ['Date', pgnDate(new Date(d.geaendert.replace(' ', 'T')))],
    ['White', d.weiss],
    ['Black', d.schwarz],
    ['Result', ergebnisVon(d)],
  ]);
  if (d.modus === 'uhr') h.set('TimeControl', `${d.minuten * 60}+${d.inkrement}`);
  if (d.grund && d.status === 'beendet') h.set('Termination', d.grundText);
  return h;
}

export const duellPgn = (d: Duell): string => AnalysisTree.fromMoves(d.startFen, d.zuege).toPgn(duellHeaders(d));
