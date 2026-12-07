<script lang="ts">
  import { LEVELS, TIME_CONTROLS, TIME_CATEGORIES } from '../lib/levels';
  import type { Settings } from '../lib/settings';
  import type { PartieKopf } from '../lib/partien';

  interface Props {
    settings: Settings;
    canCancel: boolean;
    onStart: (s: Settings) => void;
    onCancel: () => void;
    /** Zuletzt laufende, gespeicherte Partie */
    resumable?: PartieKopf;
    onResume?: () => void;
    /** Partie startet in einer Stellung aus der Analyse */
    ausStellung?: { turn: 'white' | 'black'; text: string };
  }
  let { settings, canCancel, onStart, onCancel, resumable, onResume, ausStellung }: Props = $props();

  // Startwerte aus den gespeicherten Einstellungen (bewusst nur einmal gelesen)
  // svelte-ignore state_referenced_locally
  let level = $state(settings.level);
  // svelte-ignore state_referenced_locally
  let color = $state<Settings['color']>(ausStellung ? ausStellung.turn : settings.color);
  // svelte-ignore state_referenced_locally
  let time = $state(settings.time);

  const colors: [Settings['color'], string][] = [
    ['white', 'Weiß'],
    ['random', 'Zufall'],
    ['black', 'Schwarz'],
  ];
</script>

<div class="overlay" role="presentation">
  <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="ng-title" tabindex="-1" onkeydown={(e) => e.key === 'Escape' && canCancel && onCancel()}>
    <h2 id="ng-title">{ausStellung ? 'Gegen den Computer weiterspielen' : 'Neue Partie gegen den Computer'}</h2>

    {#if ausStellung}
      <p class="ab-stellung">{ausStellung.text}</p>
    {:else if resumable && onResume}
      <div class="fortsetzen">
        <div>
          <strong>Laufende Partie fortsetzen</strong>
          <small>{resumable.titel} · {resumable.zuege} {resumable.zuege === 1 ? 'Zug' : 'Züge'}</small>
        </div>
        <button class="haupt" onclick={onResume}>Fortsetzen</button>
      </div>
    {/if}

    <fieldset>
      <legend>Spielstärke</legend>
      <div class="grid levels">
        {#each LEVELS as l}
          <label class="opt" class:aktiv={level === l.id}>
            <input type="radio" name="level" value={l.id} bind:group={level} />
            <span class="nr">{l.id}</span>
            <span class="name">{l.name}</span>
            <span class="elo">{l.elo}</span>
          </label>
        {/each}
      </div>
    </fieldset>

    <fieldset>
      <legend>Deine Farbe</legend>
      <div class="grid three">
        {#each colors as [c, name]}
          <label class="opt" class:aktiv={color === c}>
            <input type="radio" name="color" value={c} bind:group={color} />
            <span class="name">{name}</span>
          </label>
        {/each}
      </div>
    </fieldset>

    <fieldset>
      <legend>Bedenkzeit</legend>
      {#each TIME_CATEGORIES as cat}
        <div class="kategorie" class:ohne={cat === 'Ohne'}>
          {#if cat !== 'Ohne'}<span class="kat-name">{cat}</span>{/if}
          <div class="grid times">
            {#each TIME_CONTROLS.filter((t) => t.category === cat) as t}
              <label class="opt" class:aktiv={time === t.id}>
                <input type="radio" name="time" value={t.id} bind:group={time} />
                <span class="name">{t.name}</span>
              </label>
            {/each}
          </div>
        </div>
      {/each}
      <p class="hinweis">Minuten pro Spieler + Sekunden Gutschrift pro Zug.</p>
    </fieldset>

    <div class="actions">
      {#if canCancel}<button class="leise" onclick={onCancel}>Abbrechen</button>{/if}
      <button class="haupt" onclick={() => onStart({ ...settings, level, color, time })}>Partie starten</button>
    </div>
  </div>
</div>

<style>
  .ab-stellung {
    margin: 0 0 0.8rem;
    padding: 0.5rem 0.7rem;
    border-radius: 8px;
    background: var(--akzent-hell);
  }
  .fortsetzen {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 0.7rem 0.9rem;
    margin-bottom: 1rem;
    border-radius: 8px;
    background: var(--akzent-hell);
  }
  .fortsetzen div {
    display: grid;
  }
  .fortsetzen small {
    color: var(--leise);
  }
  .overlay {
    position: fixed;
    inset: 0;
    background: rgb(0 0 0 / 0.5);
    display: grid;
    place-items: center;
    z-index: 40;
    padding: 1rem;
    overflow-y: auto;
  }
  .dialog {
    background: var(--karte);
    color: var(--text);
    border-radius: 12px;
    padding: 1.25rem 1.5rem;
    width: min(560px, 100%);
    box-shadow: 0 10px 40px rgb(0 0 0 / 0.3);
  }
  h2 {
    margin: 0 0 1rem;
    font-size: 1.25rem;
  }
  fieldset {
    border: 0;
    padding: 0;
    margin: 0 0 1rem;
  }
  legend {
    font-weight: 600;
    margin-bottom: 0.4rem;
  }
  .grid {
    display: grid;
    gap: 0.4rem;
  }
  .levels {
    grid-template-columns: repeat(3, 1fr);
  }
  .three {
    grid-template-columns: repeat(3, 1fr);
  }
  .times {
    grid-template-columns: repeat(5, minmax(0, 1fr));
  }
  .kategorie {
    display: grid;
    grid-template-columns: 7.5rem 1fr;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.4rem;
  }
  .kategorie.ohne {
    grid-template-columns: 1fr;
  }
  .kategorie.ohne .times {
    grid-template-columns: max-content;
  }
  .kategorie.ohne .opt {
    white-space: nowrap;
    padding-inline: 1rem;
  }
  .kat-name {
    font-size: 0.88rem;
    font-weight: 600;
    color: var(--leise);
  }
  .hinweis {
    font-size: 0.8rem;
    color: var(--leise);
    margin: 0.2rem 0 0;
  }
  @media (max-width: 520px) {
    .kategorie {
      grid-template-columns: 1fr;
      gap: 0.2rem;
    }
    .times {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }
  }
  .opt {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 0.55rem 0.4rem;
    border: 2px solid var(--rand);
    border-radius: 8px;
    cursor: pointer;
    text-align: center;
    background: var(--feld);
  }
  .opt input {
    position: absolute;
    opacity: 0;
    pointer-events: none;
  }
  .opt:has(input:focus-visible) {
    outline: 3px solid var(--fokus);
  }
  .opt.aktiv {
    border-color: var(--akzent);
    background: var(--akzent-hell);
  }
  .nr {
    font-size: 1.3rem;
    font-weight: 700;
  }
  .name {
    font-size: 0.9rem;
  }
  .elo {
    font-size: 0.8rem;
    color: var(--leise);
  }
  .actions {
    display: flex;
    justify-content: flex-end;
    gap: 0.5rem;
  }
  @media (max-width: 480px) {
    .levels {
      grid-template-columns: repeat(2, 1fr);
    }
  }
</style>
