<script lang="ts">
  import { onMount, onDestroy } from 'svelte';
  import { Chessground } from 'chessground';
  import type { Api } from 'chessground/api';
  import type { Key, Color as CgColor } from 'chessground/types';
  import type { DrawShape } from 'chessground/draw';
  import { settings, persistSettings } from '../lib/store.svelte';
  import { applyBoardSize, BRETT_MIN } from '../lib/settings';

  interface Props {
    fen: string;
    orientation: CgColor;
    turnColor: CgColor;
    /** Farbe, die ziehen darf (undefined = niemand) */
    movableColor?: CgColor;
    dests: Map<Key, Key[]>;
    lastMove?: [Key, Key];
    check: boolean;
    showDests: boolean;
    shapes?: DrawShape[];
    onMove: (from: Key, to: Key) => void;
  }

  let { fen, orientation, turnColor, movableColor, dests, lastMove, check, showDests, shapes = [], onMove }: Props = $props();

  let el: HTMLDivElement;
  let cg: Api | undefined;

  onMount(() => {
    cg = Chessground(el, {
      fen,
      orientation,
      coordinates: true,
      animation: { enabled: true, duration: 180 },
      highlight: { lastMove: true, check: true },
      premovable: { enabled: false },
      draggable: { enabled: true, showGhost: true },
      drawable: { enabled: true },
      movable: {
        free: false,
        rookCastle: true,
        events: { after: (orig, dest) => onMove(orig, dest) },
      },
    });
  });

  // Wird das Brett sichtbar oder ändert sich seine Größe, muss chessground neu zeichnen.
  let visible = $state(false);
  let ro: ResizeObserver | undefined;
  onMount(() => {
    ro = new ResizeObserver(() => {
      visible = el.offsetWidth > 0;
      if (visible) cg?.redrawAll();
    });
    ro.observe(el);
  });

  onDestroy(() => {
    ro?.disconnect();
    cg?.destroy();
  });

  $effect(() => {
    // Unsichtbares Brett (Ansicht ausgeblendet): keine Pfeile, sonst rechnet chessground mit Größe 0 (NaN)
    if (el && el.offsetWidth === 0) cg?.setAutoShapes([]);
    cg?.set({
      fen,
      orientation,
      turnColor,
      lastMove,
      check: check ? turnColor : false,
      movable: { color: movableColor, dests: movableColor ? dests : new Map(), showDests },
    });
  });

  $effect(() => {
    // Pfeile nur zeichnen, wenn das Brett sichtbar ist (sonst ungültige SVG-Koordinaten).
    cg?.setAutoShapes(visible && el.offsetWidth > 0 ? shapes : []);
  });

  // Ziehgriff unten rechts: Brettgröße einstellen wie bei lichess (gilt für alle Bretter, wird gemerkt).
  let wrapEl: HTMLDivElement;
  let ziehen: { x: number; y: number; w: number } | undefined;
  let ziehtGerade = $state(false);

  function spalte(): HTMLElement {
    return (wrapEl.closest('.brett') as HTMLElement | null) ?? wrapEl;
  }
  function maxBreite(): number {
    // Breites Fenster: Platz neben der Seitenleiste; schmal: ganze Breite
    return window.innerWidth > 900 ? Math.max(BRETT_MIN, window.innerWidth - 390) : window.innerWidth - 16;
  }
  function setzen(px: number) {
    const w = Math.round(Math.min(maxBreite(), Math.max(BRETT_MIN, px)));
    settings.boardSize = w;
    applyBoardSize(w);
  }
  function griffRunter(e: PointerEvent) {
    e.preventDefault();
    (e.currentTarget as HTMLElement).setPointerCapture(e.pointerId);
    ziehen = { x: e.clientX, y: e.clientY, w: spalte().offsetWidth };
    ziehtGerade = true;
  }
  function griffZiehen(e: PointerEvent) {
    if (!ziehen) return;
    const dx = e.clientX - ziehen.x;
    const dy = e.clientY - ziehen.y;
    setzen(ziehen.w + (Math.abs(dx) > Math.abs(dy) ? dx : dy));
  }
  function griffLos() {
    if (!ziehen) return;
    ziehen = undefined;
    ziehtGerade = false;
    persistSettings();
  }
  function griffTaste(e: KeyboardEvent) {
    const schritt = e.shiftKey ? 50 : 10;
    const w = spalte().offsetWidth;
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown' || e.key === '+') setzen(w + schritt);
    else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp' || e.key === '-') setzen(w - schritt);
    else if (e.key === 'Home' || e.key === '0') settings.boardSize = 0;
    else return;
    e.preventDefault();
    applyBoardSize(settings.boardSize);
    persistSettings();
  }
  function zuruecksetzen() {
    settings.boardSize = 0;
    applyBoardSize(0);
    persistSettings();
  }
</script>

<div class="board-wrap" bind:this={wrapEl}>
  <div class="cg-wrap" bind:this={el}></div>
  <div
    class="groesse"
    class:aktiv={ziehtGerade}
    role="slider"
    tabindex="0"
    aria-label="Brettgröße"
    aria-valuemin={BRETT_MIN}
    aria-valuemax={1400}
    aria-valuenow={settings.boardSize || undefined}
    aria-valuetext={settings.boardSize ? settings.boardSize + ' Pixel' : 'automatisch'}
    title="Brettgröße ändern: ziehen · Doppelklick = automatisch"
    onpointerdown={griffRunter}
    onpointermove={griffZiehen}
    onpointerup={griffLos}
    onpointercancel={griffLos}
    ondblclick={zuruecksetzen}
    onkeydown={griffTaste}
  ></div>
</div>

<style>
  /* Rahmen ums Brett; die Koordinaten stehen darin, nicht auf den Feldern. */
  .board-wrap {
    --rb: clamp(16px, 2.6vmin, 24px);
    width: 100%;
    aspect-ratio: 1 / 1;
    position: relative;
    box-sizing: border-box;
    padding: var(--rb);
    background: var(--rahmen, #3a3732);
    border-radius: 6px;
    box-shadow: 0 2px 8px rgb(0 0 0 / 0.25);
  }
  .cg-wrap {
    width: 100%;
    height: 100%;
  }
  /* Ziehgriff in der rechten unteren Rahmenecke (liegt nicht über den Feldern) */
  .groesse {
    position: absolute;
    right: 0;
    bottom: 0;
    width: calc(var(--rb) + 6px);
    height: calc(var(--rb) + 6px);
    cursor: nwse-resize;
    touch-action: none;
    border-bottom-right-radius: 6px;
    background:
      linear-gradient(135deg, transparent 0 55%, rgb(255 255 255 / 0.45) 55% 62%, transparent 62% 70%, rgb(255 255 255 / 0.45) 70% 77%, transparent 77%);
    opacity: 0.55;
    z-index: 3;
  }
  .groesse:hover,
  .groesse.aktiv,
  .groesse:focus-visible {
    opacity: 1;
  }
</style>
