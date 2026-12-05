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
}

const KEY = 'schach.einstellungen.v1';
const DEFAULTS: Settings = { level: 3, color: 'white', time: 'none', sound: true, board: 'braun', showDests: true, engineOn: true, explorerSource: 'meister' };

export function loadSettings(): Settings {
  try {
    const raw = localStorage.getItem(KEY);
    return raw ? { ...DEFAULTS, ...JSON.parse(raw) } : { ...DEFAULTS };
  } catch {
    return { ...DEFAULTS };
  }
}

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
