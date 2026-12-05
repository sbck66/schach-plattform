/**
 * Eröffnungsnamen (ECO) – Daten aus github.com/lichess-org/chess-openings (CC0),
 * Namen ins Deutsche übertragen. Werden erst bei Bedarf nachgeladen.
 */

export interface Opening {
  eco: string;
  name: string;
  nameEn: string;
  /** SAN-Züge (englische Figurenbuchstaben) bis zur Stellung */
  san: string;
  epd: string;
}

type Raw = [string, string, string, string, string];

export class Openings {
  private byEpd = new Map<string, Opening>();
  readonly all: Opening[];

  constructor(raw: Raw[]) {
    this.all = raw.map(([eco, name, nameEn, san, epd]) => ({ eco, name, nameEn, san, epd }));
    for (const o of this.all) {
      // Bei mehreren Namen für dieselbe Stellung gewinnt der erste (kürzeste Zugfolge).
      if (!this.byEpd.has(o.epd)) this.byEpd.set(o.epd, o);
    }
  }

  get(fen: string): Opening | undefined {
    return this.byEpd.get(epd(fen));
  }

  /** Name der zuletzt benannten Stellung entlang einer Zugfolge (Liste von FENs, Start zuerst). */
  forLine(fens: string[]): Opening | undefined {
    for (let i = fens.length - 1; i >= 0; i--) {
      const o = this.get(fens[i]);
      if (o) return o;
    }
    return undefined;
  }

  search(query: string, limit = 30): Opening[] {
    const words = query
      .toLowerCase()
      .split(/\s+/)
      .filter(Boolean);
    if (!words.length) return [];
    const out: Opening[] = [];
    for (const o of this.all) {
      const hay = `${o.eco} ${o.name} ${o.nameEn}`.toLowerCase();
      if (words.every((w) => hay.includes(w))) {
        out.push(o);
        if (out.length >= limit) break;
      }
    }
    return out;
  }
}

/** Die ersten vier FEN-Felder (Stellung, Zugrecht, Rochade, en passant). */
export const epd = (fen: string): string => fen.split(' ').slice(0, 4).join(' ');

let loading: Promise<Openings> | undefined;
export function loadOpenings(): Promise<Openings> {
  loading ??= import('../data/eroeffnungen.json').then((m) => new Openings(m.default as unknown as Raw[]));
  return loading;
}
