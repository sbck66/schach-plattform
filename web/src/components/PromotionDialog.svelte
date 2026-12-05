<script lang="ts">
  import type { Role } from 'chessops/types';

  interface Props {
    color: 'white' | 'black';
    onPick: (role: Role | undefined) => void;
  }
  let { color, onPick }: Props = $props();
  const roles: [Role, string][] = [
    ['queen', 'Dame'],
    ['rook', 'Turm'],
    ['bishop', 'Läufer'],
    ['knight', 'Springer'],
  ];
</script>

<div class="overlay" role="presentation" onclick={() => onPick(undefined)}>
  <div class="dialog" role="dialog" aria-label="Umwandlung wählen" tabindex="-1" onclick={(e) => e.stopPropagation()} onkeydown={(e) => e.key === 'Escape' && onPick(undefined)}>
    <p>Umwandeln in:</p>
    <div class="choices cg-wrap">
      {#each roles as [role, name]}
        <button class="choice" onclick={() => onPick(role)} aria-label={name} title={name}>
          <piece class="{color} {role}"></piece>
        </button>
      {/each}
    </div>
  </div>
</div>

<style>
  .overlay {
    position: fixed;
    inset: 0;
    background: rgb(0 0 0 / 0.45);
    display: grid;
    place-items: center;
    z-index: 50;
  }
  .dialog {
    background: var(--karte);
    color: var(--text);
    padding: 1rem 1.25rem;
    border-radius: 10px;
    text-align: center;
  }
  .choices {
    display: flex;
    gap: 0.5rem;
    width: auto;
    height: auto;
  }
  .choice {
    width: 72px;
    height: 72px;
    padding: 4px;
    border-radius: 8px;
    background: var(--feld);
    border: 2px solid transparent;
    position: relative;
  }
  .choice:hover,
  .choice:focus-visible {
    border-color: var(--akzent);
  }
  .choice :global(piece) {
    position: absolute;
    inset: 4px;
    width: calc(100% - 8px);
    height: calc(100% - 8px);
    background-size: cover;
  }
</style>
