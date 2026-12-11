/** Einstellungen werden nur im Browser gespeichert (localStorage), nie auf dem Server. */
export interface Settings {
  level: number;
  color: 'white' | 'black' | 'random';
  time: string;
  sound: boolean;
  board: string;
  showDests: boolean;
  /** Engine-Analyse in der Analyse-Ansicht eingeschaltet */
  engineOn: boolean;
  /** Datenbasis der Eröffnungsdatenbank */
  explorerSource: 'meister' | 'online';
  /** Figurensatz (Ordner unter figuren/) */
  pieces: string;
  /** Hell/Dunkel-Modus: automatisch nach System, hell oder dunkel */
  theme: 'auto' | 'hell' | 'dunkel';
  /** Analyse: Notation, Kommentare und Engine ausblenden (zum Lösen von Aufgaben) */
  hideNotation: boolean;
  /** Analyse: Eröffnungsbuch unter dem Eröffnungsnamen eingeblendet */
  bookOpen: boolean;
  /** Spielen: Eröffnungsbuch eingeblendet */
  bookOpenPlay: boolean;
  /** Brettbreite in Pixeln, mit dem Ziehgriff eingestellt (0 = automatisch) */
  boardSize: number;
  /** Spielen: Bewertungsbalken neben dem Brett */
  evalBarPlay: boolean;
}

const KEY = 'schach.einstellungen.v1';
const DEFAULTS: Settings = { level: 3, color: 'white', time: 'none', sound: true, board: 'braun', showDests: true, engineOn: true, explorerSource: 'meister', pieces: 'cburnett', theme: 'auto', hideNotation: false, bookOpen: false, bookOpenPlay: false, boardSize: 0, evalBarPlay: true };

export function loadSettings(): Settings {
  try {
    const raw = localStorage.getItem(KEY);
    return raw ? { ...DEFAULTS, ...JSON.parse(raw) } : { ...DEFAULTS };
  } catch {
    return { ...DEFAULTS };
  }
}

/** Setzt data-theme am <html> (ohne Attribut: nach System). */
export function applyTheme(theme: Settings['theme']): void {
  if (theme === 'auto') delete document.documentElement.dataset.theme;
  else document.documentElement.dataset.theme = theme;
}

/** Tatsächlich angezeigter Modus. */
export const effectiveTheme = (theme: Settings['theme']): 'hell' | 'dunkel' =>
  theme === 'auto' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dunkel' : 'hell') : theme;

export function saveSettings(s: Settings): void {
  try {
    localStorage.setItem(KEY, JSON.stringify(s));
  } catch {
    /* privater Modus o. ä. – dann eben ohne Speichern */
  }
}

export const BOARD_THEMES: { id: string; name: string; light: string; dark: string }[] = [
  { id: 'braun', name: 'Holz', light: '#f0d9b5', dark: '#b58863' },
  { id: 'blau', name: 'Blau', light: '#dee3e6', dark: '#8ca2ad' },
  { id: 'gruen', name: 'Grün', light: '#ebecd0', dark: '#739552' },
  { id: 'kontrast', name: 'Hoher Kontrast', light: '#ffffff', dark: '#4a6b8a' },
];

/** Figurensätze mit freier Lizenz (Dateien unter public/figuren/<id>/). */
export const PIECE_SETS: { id: string; name: string; credit: string }[] = [
  { id: 'cburnett', name: 'Klassisch', credit: 'Colin M.L. Burnett, GPL-2.0-or-later' },
  { id: 'merida', name: 'Merida', credit: 'Armando Hernández Marroquín, GPL-2.0-or-later' },
  { id: 'mpchess', name: 'MP-Chess', credit: 'Maxime Chupin, GPL-3.0-or-later' },
  { id: 'chessnut', name: 'Chessnut', credit: 'Alexis Luengas, Apache-2.0' },
  { id: 'fantasy', name: 'Fantasy', credit: 'Maurizio Monge, MIT' },
];

/** Kleinste einstellbare Brettbreite in Pixeln */
export const BRETT_MIN = 200;

/** Setzt die Brettbreite als CSS-Variable am <html> (0 = automatisch). */
export function applyBoardSize(px: number): void {
  const st = document.documentElement.style;
  if (px > 0) st.setProperty('--brett-groesse', Math.round(Math.max(BRETT_MIN, px)) + 'px');
  else st.removeProperty('--brett-groesse');
}
