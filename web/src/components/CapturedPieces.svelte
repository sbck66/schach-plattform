<script lang="ts">
  import { captured } from '../lib/material';

  interface Props {
    fen: string;
  }
  let { fen }: Props = $props();
  const c = $derived(captured(fen));
  const NAMES: Record<string, string> = { queen: 'Dame', rook: 'Turm', bishop: 'Läufer', knight: 'Springer', pawn: 'Bauer' };
  const label = (list: string[]) => (list.length ? list.map((r) => NAMES[r]).join(', ') : 'keine');
</script>

<div class="geschlagen cg-wrap" aria-label="Geschlagene Steine und Figuren">
  <div class="spalte" aria-label={`Geschlagen, Weiß: ${label(c.white)}`}>
    {#each c.white as r, i}<piece class="white {r}" class:neu={i > 0 && c.white[i - 1] !== r}></piece>{/each}
    {#if c.diff > 0}<span class="plus" title="Materialvorteil Weiß">+{c.diff}</span>{/if}
  </div>
  <div class="spalte rechts" aria-label={`Geschlagen, Schwarz: ${label(c.black)}`}>
    {#if c.diff < 0}<span class="plus" title="Materialvorteil Schwarz">+{-c.diff}</span>{/if}
    {#each c.black as r, i}<piece class="black {r}" class:neu={i > 0 && c.black[i - 1] !== r}></piece>{/each}
  </div>
</div>

<style>
  .geschlagen {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.5rem;
    border: 1px solid var(--rand);
    border-radius: 7px;
    background: var(--feld);
    padding: 0.3rem 0.45rem;
    min-height: 2.1rem;
    /* chessground setzt .cg-wrap sonst auf Brettgröße */
    width: auto;
    height: auto;
    position: static;
  }
  .spalte {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    min-height: 1.85rem;
  }
  .spalte.rechts {
    justify-content: flex-end;
    border-left: 1px solid var(--rand);
  }
  .geschlagen :global(piece) {
    position: static;
    display: inline-block;
    width: 1.75rem;
    height: 1.75rem;
    margin-right: -0.55rem;
    background-size: cover;
    transform: none;
  }
  .geschlagen :global(piece.neu) {
    margin-left: 0.5rem;
  }
  .plus {
    font-size: 0.85rem;
    font-weight: 700;
    color: var(--leise);
    margin: 0 0.5rem;
  }
</style>
