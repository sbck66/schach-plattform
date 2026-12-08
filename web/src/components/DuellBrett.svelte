<script lang="ts">
  import { onDestroy, onMount, tick, untrack } from 'svelte';
  import { chessgroundDests } from 'chessops/compat';
  import type { Role } from 'chessops/types';
  import type { Key } from 'chessground/types';

  import Board from './Board.svelte';
  import CapturedPieces from './CapturedPieces.svelte';
  import PromotionDialog from './PromotionDialog.svelte';
  import { Game } from '../lib/game';
  import { formatClock } from '../lib/clock';
  import { sounds } from '../lib/sound';
  import { settings } from '../lib/store.svelte';
  import { aktion, duellPgn, farbeName, fristText, modusText, stand, type Duell, type Farbe, type Zugang } from '../lib/duell';

  interface Props {
    zugang: Zugang;
    /** bereits geladener Stand (sonst wird er geholt) */
    start?: Duell;
    /** nur Betreiber: zurück zur Übersicht */
    onBack?: () => void;
    /** nur Betreiber: Partie in der Analyse öffnen */
    onAnalyze?: (d: Duell) => void;
    /** wird bei jedem neuen Stand aufgerufen (z. B. zum Speichern nach Partieende) */
    onUpdate?: (d: Duell) => void;
  }
  let { zugang, start, onBack, onAnalyze, onUpdate }: Props = $props();

  const promoChar: Record<string, string> = { queen: 'q', rook: 'r', bishop: 'b', knight: 'n' };
  const cg = (f: Farbe) => (f === 'w' ? 'white' : 'black') as 'white' | 'black';

  const anfang = untrack(() => start);
  let d = $state.raw<Duell | undefined>(anfang);
  let geholt = performance.now(); // Zeitpunkt, zu dem d vom Server kam
  let now = $state(performance.now());
  let fehler = $state('');
  let sendet = $state(false);
  let promotion = $state<{ from: Key; to: Key } | undefined>();
  let orientation = $state<'white' | 'black'>(anfang ? cg(anfang.meineFarbe) : 'white');
  let kopiert = $state(false);
  /** lokal gespielter, noch nicht bestätigter Zug */
  let vorlaeufig = $state<string | undefined>();

  function setzen(neu: Duell, ton = true) {
    const alt = d;
    if (alt && neu.version < alt.version && neu.serverZeit <= alt.serverZeit) return;
    if (!alt) orientation = cg(neu.meineFarbe);
    d = neu;
    geholt = performance.now();
    now = geholt;
    if (ton && alt) {
      if (neu.status === 'beendet' && alt.status === 'laeuft') sounds.end();
      else if (neu.zuege.length > alt.zuege.length && !vorlaeufig) {
        const g = game;
        const last = g.lastPly;
        if (last?.check) sounds.check();
        else if (last?.capture) sounds.capture();
        else sounds.move();
      }
    }
    onUpdate?.(neu);
  }

  /** Partie aus Startstellung und Zügen (plus vorläufigem eigenem Zug). */
  const game = $derived.by(() => {
    const g = new Game(d?.startFen);
    for (const m of d?.zuege ?? []) if (!g.play(m)) break;
    if (vorlaeufig) g.play(vorlaeufig);
    return g;
  });

  const laeuft = $derived(d?.status === 'laeuft');
  const meine = $derived(d ? cg(d.meineFarbe) : 'white');
  const gegner = $derived(meine === 'white' ? 'black' : 'white');
  const binDran = $derived(!!d && laeuft && d.gastBeigetreten && game.turn === meine && !vorlaeufig && !sendet);
  const name = (c: 'white' | 'black') => (d ? (c === 'white' ? d.weiss : d.schwarz) : '');
  const rows = $derived(game.moveRows());
  const last = $derived(game.lastPly);

  function uhr(c: 'white' | 'black'): number {
    if (!d) return 0;
    const t = c === 'white' ? d.uhrWeiss : d.uhrSchwarz;
    return d.uhrLaeuft && cg(d.uhrLaeuft) === c && !vorlaeufig ? Math.max(0, t - (now - geholt)) : t;
  }
  const uhrAn = $derived(d?.modus === 'uhr');
  const fristRest = $derived(d?.frist ? d.frist - d.serverZeit - (now - geholt) : null);

  const status = $derived.by(() => {
    if (!d) return fehler || 'Lade …';
    if (d.status === 'beendet') {
      const e = d.ergebnis === '1-0' ? 'Weiß gewinnt' : d.ergebnis === '0-1' ? 'Schwarz gewinnt' : d.ergebnis === '1/2-1/2' ? 'Remis' : 'Partie abgebrochen';
      return d.grund === 'abgebrochen' ? e : `${e} – ${d.grundText}`;
    }
    if (!d.gastBeigetreten) return 'Warte, bis dein Gegner den Link öffnet …';
    if (sendet || vorlaeufig) return 'Zug wird gesendet …';
    if (game.turn === meine) return game.pos.isCheck() ? 'Schach! Du bist am Zug.' : 'Du bist am Zug.';
    return `${name(gegner)} ist am Zug …`;
  });

  async function holen() {
    try {
      setzen(await stand(zugang));
      fehler = '';
    } catch (e) {
      fehler = (e as Error).message;
    }
  }

  async function senden(was: string, daten: Record<string, unknown> = {}) {
    sendet = true;
    try {
      setzen(await aktion(zugang, was, daten), false);
      fehler = '';
    } catch (e) {
      fehler = (e as Error).message;
      await holen();
    } finally {
      sendet = false;
      vorlaeufig = undefined;
    }
  }

  function onBoardMove(from: Key, to: Key) {
    if (!binDran) {
      d = d ? { ...d } : d; // Brett zurücksetzen
      return;
    }
    if (game.needsPromotion(from, to)) {
      promotion = { from, to };
      return;
    }
    ziehen(from + to);
  }

  function onPromotion(role: Role | undefined) {
    const p = promotion;
    promotion = undefined;
    if (p && role) ziehen(p.from + p.to + promoChar[role]);
    else d = d ? { ...d } : d;
  }

  function ziehen(uci: string) {
    if (!d) return;
    const g = new Game(d.startFen);
    for (const m of d.zuege) g.play(m);
    const ply = g.play(uci);
    if (!ply) {
      d = { ...d };
      return;
    }
    if (g.isOver) sounds.end();
    else if (ply.check) sounds.check();
    else if (ply.capture) sounds.capture();
    else sounds.move();
    vorlaeufig = ply.uci;
    void senden('ziehen', { uci: ply.uci, ply: d.zuege.length });
  }

  function aufgeben() {
    if (confirm('Partie wirklich aufgeben?')) void senden('aufgeben');
  }
  function abbrechen() {
    if (confirm('Partie ohne Ergebnis abbrechen? Der Einladungslink zeigt dann nur noch das Ende.')) void senden('abbrechen');
  }

  async function linkKopieren() {
    if (!d?.link) return;
    try {
      await navigator.clipboard.writeText(d.link);
    } catch {
      prompt('Link zum Kopieren:', d.link);
      return;
    }
    kopiert = true;
    setTimeout(() => (kopiert = false), 2000);
  }

  function pgnHerunterladen() {
    if (!d) return;
    const blob = new Blob([duellPgn(d)], { type: 'application/x-chess-pgn' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `${d.weiss}-${d.schwarz}.pgn`.replace(/[^\wäöüÄÖÜß.-]+/g, '_');
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  }

  // ---------- Abfragen ----------
  // Uhrpartie: jede Sekunde, solange der Gegner am Zug ist; Fernschach nur alle 20 s.
  let pollTimer: ReturnType<typeof setTimeout> | undefined;
  let tickTimer: ReturnType<typeof setInterval> | undefined;
  function planen() {
    clearTimeout(pollTimer);
    let ms = 1000;
    if (d) {
      if (d.status === 'beendet') ms = 15000;
      else if (d.modus === 'fern') ms = 20000;
      else if (game.turn === meine && d.gastBeigetreten) ms = 3000; // nur Remisangebot / Aufgabe des Gegners
    }
    if (document.hidden) ms = Math.max(ms, 10000);
    pollTimer = setTimeout(async () => {
      if (!sendet && !vorlaeufig) await holen();
      planen();
    }, ms);
  }

  onMount(() => {
    if (!d) void holen().then(planen);
    else planen();
    tickTimer = setInterval(() => {
      if (!d || !laeuft) return;
      now = performance.now();
      // Uhr auf 0: Server stellt die Zeitüberschreitung fest
      if (d.uhrLaeuft && uhr(cg(d.uhrLaeuft)) <= 0 && !sendet) void holen();
    }, 200);
  });
  onDestroy(() => {
    clearTimeout(pollTimer);
    clearInterval(tickTimer);
  });
  function sichtbar() {
    if (!document.hidden) {
      void holen();
      planen();
    }
  }

  let movesEl: HTMLDivElement | undefined = $state();
  $effect(() => {
    rows.length;
    void tick().then(() => movesEl && (movesEl.scrollTop = movesEl.scrollHeight));
  });

  const flip = () => (orientation = orientation === 'white' ? 'black' : 'white');
</script>

<svelte:document onvisibilitychange={sichtbar} />

<main>
  <section class="brett" aria-label="Schachbrett">
    <Board
      fen={game.fen}
      {orientation}
      turnColor={game.turn}
      movableColor={binDran ? meine : undefined}
      dests={chessgroundDests(game.pos) as Map<Key, Key[]>}
      lastMove={last ? [last.from as Key, last.to as Key] : undefined}
      check={game.pos.isCheck()}
      showDests={settings.showDests}
      onMove={onBoardMove}
    />
  </section>

  <aside class="panel">
    {#if d}
      {#if uhrAn}
        <div class="uhr gegner" class:laeuft={d.uhrLaeuft && cg(d.uhrLaeuft) === gegner} class:knapp={uhr(gegner) < 20000}>
          <span>{name(gegner)}</span><strong>{formatClock(uhr(gegner))}</strong>
        </div>
      {/if}
      <div class="info">
        <div class="gegnerinfo">
          {name(gegner)} <small>({farbeName(gegner === 'white' ? 'w' : 'b')})</small>
          <small>{' · ' + modusText(d)}</small>
        </div>
        <p class="status" class:ende={d.status === 'beendet'} role="status" aria-live="polite">{status}</p>
        {#if d.modus === 'fern' && laeuft && fristRest !== null}
          <p class="frist" class:knapp={fristRest < 6 * 3600000}>
            {game.turn === meine ? 'Dein Zug ist fällig in ' : 'Antwort fällig in '}<strong>{fristText(fristRest)}</strong>
          </p>
        {/if}
        {#if laeuft && d.remis && d.remis !== d.meineFarbe}
          <div class="angebot" role="alert">
            <span>{name(gegner)} bietet Remis an.</span>
            <button onclick={() => senden('remis', { was: 'annehmen' })} disabled={sendet}>Annehmen</button>
            <button onclick={() => senden('remis', { was: 'ablehnen' })} disabled={sendet}>Ablehnen</button>
          </div>
        {:else if laeuft && d.remis === d.meineFarbe}
          <p class="hinweis">Du hast Remis angeboten.</p>
        {/if}
        {#if fehler}<p class="speicherstand fehler">{fehler}</p>{/if}
      </div>

      {#if d.link && laeuft && !d.gastBeigetreten}
        <div class="einladung">
          <p>Schicke diesen Link an deinen Gegner (z. B. per Messenger oder E-Mail). Wer ihn hat, kann als {farbeName(d.meineFarbe === 'w' ? 'b' : 'w')} mitspielen.</p>
          <input readonly value={d.link} aria-label="Einladungslink" onfocus={(e) => (e.currentTarget as HTMLInputElement).select()} />
          <button onclick={linkKopieren}>{kopiert ? '✓ Kopiert' : 'Link kopieren'}</button>
        </div>
      {/if}

      <CapturedPieces fen={game.fen} />

      <div class="notation fest" bind:this={movesEl} aria-label="Notation">
        {#if rows.length === 0}
          <p class="leer">Noch keine Züge.</p>
        {:else}
          <table>
            <tbody>
              {#each rows as [no, w, b]}
                <tr><td class="nr">{no}.</td><td>{w}</td><td>{b ?? ''}</td></tr>
              {/each}
            </tbody>
          </table>
        {/if}
      </div>

      {#if uhrAn}
        <div class="uhr ich" class:laeuft={d.uhrLaeuft && cg(d.uhrLaeuft) === meine && !vorlaeufig} class:knapp={uhr(meine) < 20000}>
          <span>{name(meine)} ({farbeName(d.meineFarbe)})</span><strong>{formatClock(uhr(meine))}</strong>
        </div>
      {/if}

      <div class="knoepfe">
        {#if onBack}
          <button onclick={onBack}>Zur Übersicht</button>
        {:else if !laeuft}
          <button onclick={pgnHerunterladen}>Partie herunterladen (PGN)</button>
        {/if}
        <button onclick={flip} title="Brett drehen">Brett drehen</button>
        {#if laeuft}
          <button onclick={() => senden('remis', { was: 'anbieten' })} disabled={sendet || !d.gastBeigetreten || d.remis === d.meineFarbe || game.plies.length < 2}>Remis anbieten</button>
          <button onclick={aufgeben} disabled={sendet || !d.gastBeigetreten}>Aufgeben</button>
          {#if d.link}
            <button onclick={abbrechen} disabled={sendet}>Abbrechen</button>
            {#if d.gastBeigetreten}<button onclick={linkKopieren}>{kopiert ? '✓ Kopiert' : 'Link kopieren'}</button>{/if}
          {/if}
        {:else if onAnalyze}
          <button onclick={() => d && onAnalyze(d)} disabled={game.plies.length === 0}>Partie analysieren</button>
        {/if}
      </div>
    {:else}
      <p class="status" role="status">{status}</p>
      {#if onBack}<div class="knoepfe"><button onclick={onBack}>Zur Übersicht</button></div>{/if}
    {/if}
  </aside>
</main>

{#if promotion}
  <PromotionDialog color={meine} onPick={onPromotion} />
{/if}

<style>
  .frist {
    margin: 0.3rem 0 0;
  }
  .frist.knapp strong {
    color: #c0392b;
  }
  .angebot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.4rem;
    margin-top: 0.5rem;
    padding: 0.5rem 0.6rem;
    border-radius: 8px;
    background: var(--akzent-hell);
  }
  .angebot span {
    flex: 1 1 100%;
    font-weight: 600;
  }
  .hinweis {
    color: var(--leise);
    margin: 0.3rem 0 0;
  }
  .einladung {
    display: grid;
    gap: 0.4rem;
    padding: 0.6rem;
    border: 1px dashed var(--akzent);
    border-radius: 8px;
  }
  .einladung p {
    margin: 0;
  }
  .einladung input {
    width: 100%;
    padding: 0.4rem;
    font: inherit;
    font-size: 0.85rem;
    background: var(--feld);
    color: var(--text);
    border: 1px solid var(--rand);
    border-radius: 6px;
  }
</style>
