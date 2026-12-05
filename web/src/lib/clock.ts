import type { Color } from 'chessops/types';

/** Schachuhr in Millisekunden. */
export class Clock {
  white: number;
  black: number;
  running: Color | undefined;
  private since = 0;

  constructor(
    readonly initialMs: number,
    readonly incrementMs: number,
  ) {
    this.white = initialMs;
    this.black = initialMs;
  }

  get enabled(): boolean {
    return this.initialMs > 0;
  }

  /** Aktuelle Restzeit inkl. laufender Zeit. */
  remaining(color: Color, now = performance.now()): number {
    const t = color === 'white' ? this.white : this.black;
    return this.running === color ? Math.max(0, t - (now - this.since)) : t;
  }

  start(color: Color, now = performance.now()): void {
    if (!this.enabled) return;
    this.running = color;
    this.since = now;
  }

  /** Zug gemacht: Zeit des Ziehenden abbuchen, Inkrement gutschreiben, Uhr des Gegners starten. */
  press(mover: Color, now = performance.now()): void {
    if (!this.enabled) return;
    const left = this.remaining(mover, now) + (this.running === mover ? this.incrementMs : 0);
    if (mover === 'white') this.white = left;
    else this.black = left;
    this.start(mover === 'white' ? 'black' : 'white', now);
  }

  stop(now = performance.now()): void {
    if (this.running) {
      const c = this.running;
      const left = this.remaining(c, now);
      if (c === 'white') this.white = left;
      else this.black = left;
    }
    this.running = undefined;
  }

  /** Farbe, deren Zeit abgelaufen ist, oder undefined. */
  flagged(now = performance.now()): Color | undefined {
    return this.running && this.remaining(this.running, now) <= 0 ? this.running : undefined;
  }
}

export const formatClock = (ms: number): string => {
  const s = Math.ceil(ms / 1000);
  if (ms < 10000 && ms > 0) {
    return `0:0${Math.floor(ms / 1000)}.${Math.floor((ms % 1000) / 100)}`;
  }
  if (s >= 3600) {
    return `${Math.floor(s / 3600)}:${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
  }
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
};
