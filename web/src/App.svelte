<script lang="ts">
  import Play from './components/Play.svelte';
  import Analysis from './components/Analysis.svelte';
  import AboutDialog from './components/AboutDialog.svelte';
  import { BOARD_THEMES } from './lib/settings';
  import { settings, type Handoff } from './lib/store.svelte';

  type Route = 'spielen' | 'analyse';
  const fromHash = (): Route => (location.hash.startsWith('#/analyse') ? 'analyse' : 'spielen');

  let route = $state<Route>(fromHash());
  let showAbout = $state(false);
  let incoming = $state.raw<Handoff | undefined>();
  let analysisVisited = $state(fromHash() === 'analyse');

  $effect(() => {
    if (route === 'analyse') analysisVisited = true;
    document.title = route === 'analyse' ? 'Schach – Partie analysieren' : 'Schach – gegen den Computer spielen';
  });

  function onAnalyze(startFen: string, moves: string[], headers: Map<string, string>) {
    incoming = { startFen, moves, headers };
    location.hash = '#/analyse';
  }

  const theme = $derived(BOARD_THEMES.find((t) => t.id === settings.board) ?? BOARD_THEMES[0]);
</script>

<svelte:window onhashchange={() => (route = fromHash())} />

<div class="seite" style="--feld-hell:{theme.light};--feld-dunkel:{theme.dark}">
  <header>
    <a class="logo" href="#/">&#9822; Schach</a>
    <nav aria-label="Bereiche">
      <a href="#/" class:aktiv={route === 'spielen'} aria-current={route === 'spielen' ? 'page' : undefined}>Spielen</a>
      <a href="#/analyse" class:aktiv={route === 'analyse'} aria-current={route === 'analyse' ? 'page' : undefined}>Analyse</a>
      <span class="bald" title="Kommt in Version 0.4">Eröffnungen</span>
    </nav>
  </header>

  <div class="ansicht" hidden={route !== 'spielen'}>
    <Play {onAnalyze} active={route === 'spielen'} />
  </div>
  {#if analysisVisited}
    <div class="ansicht" hidden={route !== 'analyse'}>
      <Analysis active={route === 'analyse'} {incoming} onIncomingTaken={() => (incoming = undefined)} />
    </div>
  {/if}

  <footer>
    <button class="link" onclick={() => (showAbout = true)}>Über diese Seite</button>
  </footer>
</div>

{#if showAbout}
  <AboutDialog onClose={() => (showAbout = false)} />
{/if}
