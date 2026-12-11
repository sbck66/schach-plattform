<script lang="ts">
  import { BOARD_THEMES, PIECE_SETS } from '../lib/settings';
  import { settings, persistSettings } from '../lib/store.svelte';

  interface Props {
    onClose: () => void;
  }
  let { onClose }: Props = $props();

  const base = document.baseURI;
  const img = (set: string, p: string) => new URL(`figuren/${set}/${p}.svg`, base).href;

  function set<K extends keyof typeof settings>(k: K, v: (typeof settings)[K]) {
    settings[k] = v;
    persistSettings();
  }

  let dialog: HTMLDivElement;
  $effect(() => dialog.focus());
</script>

<div class="overlay" role="presentation" onclick={onClose}>
  <div
    class="dialog"
    role="dialog"
    aria-modal="true"
    aria-labelledby="einst-title"
    tabindex="-1"
    bind:this={dialog}
    onclick={(e) => e.stopPropagation()}
    onkeydown={(e) => e.key === 'Escape' && onClose()}
  >
    <h2 id="einst-title">Einstellungen</h2>

    <h3>Darstellung</h3>
    <div class="auswahl modi" role="radiogroup" aria-label="Hell oder dunkel">
      {#each [['auto', 'Automatisch', 'wie dein System'], ['hell', 'Hell', ''], ['dunkel', 'Dunkel', '']] as [id, name, hint]}
        <button role="radio" aria-checked={settings.theme === id} class:aktiv={settings.theme === id} onclick={() => set('theme', id as 'auto' | 'hell' | 'dunkel')}>
          <span>{name}</span>{#if hint}<small>{hint}</small>{/if}
        </button>
      {/each}
    </div>

    <h3>Figuren</h3>
    <div class="auswahl figuren" role="radiogroup" aria-label="Figurensatz">
      {#each PIECE_SETS as p}
        <button role="radio" aria-checked={settings.pieces === p.id} class:aktiv={settings.pieces === p.id} onclick={() => set('pieces', p.id)} title={p.credit}>
          <span class="vorschau" style="--hell:{BOARD_THEMES[0].light};--dunkel:{BOARD_THEMES[0].dark}">
            <img src={img(p.id, 'wN')} alt="" /><img src={img(p.id, 'bQ')} alt="" />
          </span>
          <span>{p.name}</span>
        </button>
      {/each}
    </div>

    <h3>Brettfarbe</h3>
    <div class="auswahl" role="radiogroup" aria-label="Brettfarbe">
      {#each BOARD_THEMES as t}
        <button role="radio" aria-checked={settings.board === t.id} class:aktiv={settings.board === t.id} onclick={() => set('board', t.id)}>
          <span class="farbe" style="background:conic-gradient({t.dark} 0 25%, {t.light} 0 50%, {t.dark} 0 75%, {t.light} 0)"></span>
          <span>{t.name}</span>
        </button>
      {/each}
    </div>

    <h3>Sonstiges</h3>
    <label class="zeile"><input type="checkbox" checked={settings.sound} onchange={() => set('sound', !settings.sound)} /> Töne</label>
    <label class="zeile"><input type="checkbox" checked={settings.showDests} onchange={() => set('showDests', !settings.showDests)} /> Mögliche Züge anzeigen</label>
    <label class="zeile"><input type="checkbox" checked={settings.evalBarPlay} onchange={() => set('evalBarPlay', !settings.evalBarPlay)} /> Bewertungsbalken beim Spielen</label>

    <p class="leise">Die Einstellungen werden nur in diesem Browser gespeichert.</p>
    <div class="actions"><button class="haupt" onclick={onClose}>Fertig</button></div>
  </div>
</div>

<style>
  .overlay {
    position: fixed;
    inset: 0;
    background: rgb(0 0 0 / 0.5);
    display: grid;
    place-items: center;
    z-index: 40;
    padding: 1rem;
  }
  .dialog {
    background: var(--karte);
    color: var(--text);
    border-radius: 12px;
    padding: 1.25rem 1.5rem;
    width: min(560px, 100%);
    max-height: 92vh;
    overflow-y: auto;
    outline: none;
  }
  h2 {
    margin-top: 0;
  }
  h3 {
    font-size: 1rem;
    margin: 1rem 0 0.5rem;
  }
  .auswahl {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(96px, 1fr));
    gap: 0.5rem;
  }
  .auswahl button {
    display: grid;
    justify-items: center;
    gap: 0.3rem;
    padding: 0.45rem 0.3rem;
    font-size: 0.85rem;
    border: 2px solid var(--rand);
  }
  .auswahl button.aktiv {
    border-color: var(--akzent);
    box-shadow: 0 0 0 1px var(--akzent);
    font-weight: 600;
  }
  .modi {
    grid-template-columns: repeat(3, 1fr);
  }
  .modi small {
    font-weight: 400;
    color: var(--leise);
    font-size: 0.75rem;
  }
  .vorschau {
    display: flex;
    background: linear-gradient(90deg, var(--hell) 50%, var(--dunkel) 50%);
    border-radius: 4px;
  }
  .vorschau img {
    width: 36px;
    height: 36px;
  }
  .farbe {
    width: 48px;
    height: 48px;
    border-radius: 4px;
    background-size: 50% 50% !important;
    border: 1px solid #0003;
  }
  .zeile {
    display: flex;
    gap: 0.5rem;
    align-items: center;
    margin: 0.35rem 0;
  }
  .leise {
    color: var(--leise);
    font-size: 0.88rem;
  }
  .actions {
    text-align: right;
  }
</style>
