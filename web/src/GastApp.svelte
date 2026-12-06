<script lang="ts">
  import { onMount } from 'svelte';
  import DuellBrett from './components/DuellBrett.svelte';
  import { aktion, farbeName, modusText, stand, type Duell } from './lib/duell';
  import { applyTheme, BOARD_THEMES } from './lib/settings';
  import { settings } from './lib/store.svelte';

  let { token }: { token: string } = $props();

  let d = $state.raw<Duell | undefined>();
  let fehler = $state('');
  let name = $state(localStorage.getItem('schach.gastname') ?? '');
  let email = $state('');
  let sendet = $state(false);

  $effect(() => applyTheme(settings.theme));
  const theme = $derived(BOARD_THEMES.find((t) => t.id === settings.board) ?? BOARD_THEMES[0]);

  onMount(async () => {
    document.title = 'Schach – Einladung zur Partie';
    try {
      d = await stand({ token });
    } catch (e) {
      fehler = (e as Error).message;
    }
  });

  async function beitreten(e: SubmitEvent) {
    e.preventDefault();
    sendet = true;
    fehler = '';
    try {
      d = await aktion({ token }, 'beitreten', { name, email });
      localStorage.setItem('schach.gastname', name);
    } catch (err) {
      fehler = (err as Error).message;
    } finally {
      sendet = false;
    }
  }

  const gastgeber = $derived(d ? (d.meineFarbe === 'w' ? d.schwarz : d.weiss) : '');
</script>

<div class="seite" style="--feld-hell:{theme.light};--feld-dunkel:{theme.dark}">
  <header>
    <span class="logo">&#9822; Schach</span>
    {#if d?.gastBeigetreten}<span class="wer">{d.weiss} – {d.schwarz}</span>{/if}
  </header>

  {#if d && d.gastBeigetreten}
    <div class="ansicht"><DuellBrett zugang={{ token }} start={d} /></div>
  {:else}
    <div class="einladung">
      <div class="karte">
        {#if !d}
          <h1>Einladung</h1>
          <p class={fehler ? 'fehler' : ''}>{fehler || 'Lade …'}</p>
        {:else if d.status === 'beendet'}
          <h1>Partie beendet</h1>
          <p>Diese Einladung gilt nicht mehr.</p>
        {:else}
          <h1>{gastgeber} lädt dich zu einer Partie ein</h1>
          <p>Du spielst <strong>{farbeName(d.meineFarbe)}</strong> · {modusText(d)}</p>
          <form onsubmit={beitreten}>
            <label>Dein Name <input bind:value={name} required maxlength="60" autocomplete="nickname" /></label>
            {#if d.modus === 'fern'}
              <label
                >E-Mail für Zug-Benachrichtigungen (freiwillig)
                <input type="email" bind:value={email} maxlength="190" autocomplete="email" />
              </label>
              <p class="leise">
                Du bekommst eine E-Mail, wenn du am Zug bist. Die Adresse wird nur dafür verwendet und mit der Partie gelöscht.
              </p>
            {/if}
            {#if fehler}<p class="fehler">{fehler}</p>{/if}
            <button class="haupt" disabled={sendet || !name.trim()}>Mitspielen</button>
          </form>
          <p class="leise">Speichere dir diesen Link, um später weiterzuspielen.</p>
        {/if}
      </div>
    </div>
  {/if}
</div>

<style>
  header .wer {
    color: #ccc;
  }
  .einladung {
    flex: 1;
    display: grid;
    place-items: start center;
    padding: 2rem 1rem;
  }
  .karte {
    background: var(--karte);
    border: 1px solid var(--rand);
    border-radius: 10px;
    padding: 1.25rem 1.5rem;
    max-width: 440px;
    width: 100%;
  }
  h1 {
    font-size: 1.3rem;
    margin: 0 0 0.5rem;
  }
  form {
    display: grid;
    gap: 0.7rem;
    margin: 1rem 0;
  }
  label {
    display: grid;
    gap: 0.2rem;
  }
  input {
    font: inherit;
    padding: 0.45rem 0.5rem;
    border: 1px solid var(--rand);
    border-radius: 6px;
    background: var(--feld);
    color: var(--text);
  }
  .leise {
    color: var(--leise);
    font-size: 0.9rem;
    margin: 0;
  }
  .fehler {
    color: #c0392b;
  }
</style>
