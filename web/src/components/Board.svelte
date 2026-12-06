<script lang="ts">
  import { onMount, onDestroy } from 'svelte';
  import { Chessground } from 'chessground';
  import type { Api } from 'chessground/api';
  import type { Key, Color as CgColor } from 'chessground/types';
  import type { DrawShape } from 'chessground/draw';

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
</script>

<div class="board-wrap">
  <div class="cg-wrap" bind:this={el}></div>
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
</style>
