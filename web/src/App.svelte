<script lang="ts">
  import Play from './components/Play.svelte';
  import Analysis from './components/Analysis.svelte';
  import Explorer from './components/Explorer.svelte';
  import Partien from './components/Partien.svelte';
  import Mensch from './components/Mensch.svelte';
  import type { Partie } from './lib/partien';
  import AboutDialog from './components/AboutDialog.svelte';
  import SettingsDialog from './components/SettingsDialog.svelte';
  import { applyTheme, BOARD_THEMES, effectiveTheme } from './lib/settings';
  import { settings, persistSettings, type Handoff } from './lib/store.svelte';

  type Route = 'spielen' | 'mensch' | 'analyse' | 'eroeffnungen' | 'partien';
  const fromHash = (): Route =>
    location.hash.startsWith('#/analyse')
      ? 'analyse'
      : location.hash.startsWith('#/eroeffnungen')
        ? 'eroeffnungen'
        : location.hash.startsWith('#/partien')
          ? 'partien'
          : location.hash.startsWith('#/mensch')
            ? 'mensch'
            : 'spielen';
  const TITLES: Record<Route, string> = {
    spielen: 'Schach – gegen den Computer spielen',
    analyse: 'Schach – Partie analysieren',
    eroeffnungen: 'Schach – Eröffnungsdatenbank',
    partien: 'Schach – Meine Partien',
    mensch: 'Schach – Mensch gegen Mensch',
  };

  let route = $state<Route>(fromHash());
  let showAbout = $state(false);
  let showSettings = $state(false);
  // Verwaltung und Abmelden liefert index.php (PHP) aus, nicht die App.
  const adminHref = new URL('./?p=home', document.baseURI).href;
  const logoutHref = new URL('./?p=abmelden', document.baseURI).href;

  // Hell/Dunkel-Modus
  $effect(() => applyTheme(settings.theme));
  let systemDark = $state(matchMedia('(prefers-color-scheme: dark)').matches);
  matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (e) => (systemDark = e.matches));
  const shownTheme = $derived.by(() => {
    systemDark;
    return effectiveTheme(settings.theme);
  });
  function toggleTheme() {
    settings.theme = shownTheme === 'dunkel' ? 'hell' : 'dunkel';
    persistSettings();
  }

  // Figurensatz: zusätzliches Stylesheet, das die Standardfiguren überschreibt.
  $effect(() => {
    const id = 'figuren-css';
    let el = document.getElementById(id) as HTMLLinkElement | null;
    if (settings.pieces === 'cburnett') {
      el?.remove();
      return;
    }
    if (!el) {
      el = document.createElement('link');
      el.id = id;
      el.rel = 'stylesheet';
      document.head.appendChild(el);
    }
    el.href = new URL(`figuren/${settings.pieces}/figuren.css`, document.baseURI).href;
  });
  let incoming = $state.raw<Handoff | undefined>();
  let resume = $state.raw<Partie | undefined>();
  let resumeMensch = $state.raw<Partie | undefined>();
  let playFrom = $state.raw<{ startFen: string; moves: string[] } | undefined>();
  function onPlayFrom(startFen: string, moves: string[]) {
    playFrom = { startFen, moves };
    location.hash = '#/';
  }
  let menschVisited = $state(fromHash() === 'mensch');
  let partienVisited = $state(fromHash() === 'partien');
  let analysisVisited = $state(fromHash() === 'analyse');
  let explorerVisited = $state(fromHash() === 'eroeffnungen');

  $effect(() => {
    if (route === 'analyse') analysisVisited = true;
    if (route === 'eroeffnungen') explorerVisited = true;
    if (route === 'partien') partienVisited = true;
    if (route === 'mensch') menschVisited = true;
    document.title = TITLES[route];
  });

  function onAnalyze(startFen: string, moves: string[], headers: Map<string, string>) {
    incoming = { startFen, moves, headers };
    location.hash = '#/analyse';
  }

  function openSaved(p: Partie) {
    incoming = { startFen: '', moves: [], headers: new Map(), pgn: p.pgn, doc: { id: p.id, titel: p.titel, art: p.art } };
    location.hash = '#/analyse';
  }

  function resumeSaved(p: Partie) {
    if (p.art === 'mensch') {
      resumeMensch = p;
      location.hash = '#/mensch';
      return;
    }
    resume = p;
    location.hash = '#/';
  }

  const theme = $derived(BOARD_THEMES.find((t) => t.id === settings.board) ?? BOARD_THEMES[0]);
</script>

<svelte:window onhashchange={() => (route = fromHash())} />

<div class="seite" style="--feld-hell:{theme.light};--feld-dunkel:{theme.dark}">
  <header>
    <a class="logo" href="#/">&#9822; Schach</a>
    <nav aria-label="Bereiche">
      <a href="#/" class:aktiv={route === 'spielen'} aria-current={route === 'spielen' ? 'page' : undefined}>Spielen</a>
      <a href="#/mensch" class:aktiv={route === 'mensch'} aria-current={route === 'mensch' ? 'page' : undefined}>Mensch gegen Mensch</a>
      <a href="#/analyse" class:aktiv={route === 'analyse'} aria-current={route === 'analyse' ? 'page' : undefined}>Analyse</a>
      <a href="#/eroeffnungen" class:aktiv={route === 'eroeffnungen'} aria-current={route === 'eroeffnungen' ? 'page' : undefined}>Eröffnungen</a>
      <a href="#/partien" class:aktiv={route === 'partien'} aria-current={route === 'partien' ? 'page' : undefined}>Meine Partien</a>
      <a href={adminHref}>Verwaltung</a>
    </nav>
    <button
      class="zahnrad modus"
      onclick={toggleTheme}
      title={shownTheme === 'dunkel' ? 'Heller Modus' : 'Dunkler Modus'}
      aria-label={shownTheme === 'dunkel' ? 'Heller Modus' : 'Dunkler Modus'}>{shownTheme === 'dunkel' ? '☀' : '☾'}</button
    >
    <button class="zahnrad" onclick={() => (showSettings = true)} title="Einstellungen" aria-label="Einstellungen">⚙</button>
    <a class="abmelden" href={logoutHref}>Abmelden</a>
  </header>

  <div class="ansicht" hidden={route !== 'spielen'}>
    <Play
      {onAnalyze}
      active={route === 'spielen'}
      {resume}
      onResumeTaken={() => (resume = undefined)}
      from={playFrom}
      onFromTaken={() => (playFrom = undefined)}
    />
  </div>
  {#if menschVisited}
    <div class="ansicht" hidden={route !== 'mensch'}>
      <Mensch active={route === 'mensch'} resume={resumeMensch} onResumeTaken={() => (resumeMensch = undefined)} {onAnalyze} />
    </div>
  {/if}
  {#if analysisVisited}
    <div class="ansicht" hidden={route !== 'analyse'}>
      <Analysis active={route === 'analyse'} {incoming} onIncomingTaken={() => (incoming = undefined)} {onPlayFrom} />
    </div>
  {/if}
  {#if partienVisited}
    <div class="ansicht" hidden={route !== 'partien'}>
      <Partien active={route === 'partien'} onOpen={openSaved} onResume={resumeSaved} />
    </div>
  {/if}
  {#if explorerVisited}
    <div class="ansicht" hidden={route !== 'eroeffnungen'}>
      <Explorer active={route === 'eroeffnungen'} {onAnalyze} />
    </div>
  {/if}

  <footer>
    <button class="link" onclick={() => (showAbout = true)}>Über diese Seite</button>
  </footer>
</div>

{#if showAbout}
  <AboutDialog onClose={() => (showAbout = false)} />
{/if}
{#if showSettings}
  <SettingsDialog onClose={() => (showSettings = false)} />
{/if}
