<script lang="ts">
  import { onDestroy, onMount, tick, untrack } from 'svelte';
  import { chessgroundDests } from 'chessops/compat';
  import { INITIAL_FEN } from 'chessops/fen';
  import { opposite } from 'chessops/util';
  import type { Role } from 'chessops/types';
  import type { Key } from 'chessground/types';

  import Board from './Board.svelte';
  import CapturedPieces from './CapturedPieces.svelte';
  import PromotionDialog from './PromotionDialog.svelte';
  import { Game, outcomeText } from '../lib/game';
  import { Clock, formatClock } from '../lib/clock';
  import { timeControlById, timeControlLabel } from '../lib/levels';
  import { loadOpenings, type Openings } from '../lib/openings';
  import { sounds } from '../lib/sound';
  import { settings } from '../lib/store.svelte';
  import { AnalysisTree } from '../lib/tree';
  import { pgnDate, speichern, type Partie, type SpielStand } from '../lib/partien';
  import type { LokalSetup } from '../lib/duell';

  interface Props {
    setup: LokalSetup;
    /** gespeicherte, laufende Partie zum Fortsetzen */
    resume?: Partie;
    active: boolean;
    onBack: () => void;
    onAnalyze: (startFen: string, moves: string[], headers: Map<string, string>) => void;
  }
  let { setup: setupProp, resume: resumeProp, active, onBack, onAnalyze }: Props = $props();
  // Einstellungen gelten für die ganze Partie (neue Partie = neue Komponente)
  const setup = untrack(() => setupProp);
  const resume = untrack(() => resumeProp);

  const promoChar: Record<string, string> = { queen: 'q', rook: 'r', bishop: 'b', knight: 'n' };

  let game = $state.raw(new Game());
  let rev = $state(0);
  const tc = timeControlById(setup.time);
  let clock = $state.raw(new Clock(tc.minutes * 60000, tc.increment * 1000));
  let now = $state(performance.now());
  let orientation = $state<'white' | 'black'>('white');
  let promotion = $state<{ from: Key; to: Key } | undefined>();
  let gameDate = new Date();
  const names = { white: setup.weiss.trim() || 'Weiß', black: setup.schwarz.trim() || 'Schwarz' };

  let savedId = $state<number | undefined>();
  let saveState = $state<'' | 'speichert' | 'gespeichert' | 'fehler'>('');
  let saveError = $state('');
  let saveTimer: ReturnType<typeof setTimeout> | undefined;
  let saving: Promise<unknown> = Promise.resolve();

  let openings = $state.raw<Openings | undefined>();
  loadOpenings()
    .then((o) => (openings = o))
    .catch(() => {});

  const view = $derived.by(() => {
    rev;
    const last = game.lastPly;
    return {
      fen: game.fen,
      turn: game.turn,
      dests: chessgroundDests(game.pos) as Map<Key, Key[]>,
      lastMove: last ? ([last.from, last.to] as [Key, Key]) : undefined,
      check: game.pos.isCheck(),
      rows: game.moveRows(),
      plies: game.plies.length,
      outcome: game.outcome,
    };
  });
  const opening = $derived.by(() => {
    rev;
    if (!openings || game.startFen !== INITIAL_FEN) return undefined;
    return openings.forLine([game.startFen, ...game.plies.map((p) => p.fenAfter)]);
  });
  const status = $derived(
    view.outcome
      ? outcomeText(view.outcome)
      : `${names[view.turn]} (${view.turn === 'white' ? 'Weiß' : 'Schwarz'}) ist am Zug${view.check ? ' – Schach!' : '.'}`,
  );

  // Oben steht die Seite, die gerade nicht unten ist
  const unten = $derived(orientation);
  const oben = $derived(opposite(orientation));
  const clockText = (c: 'white' | 'black') => {
    now;
    rev;
    return formatClock(clock.remaining(c, now));
  };
  const clockLow = (c: 'white' | 'black') => {
    now;
    return clock.enabled && clock.remaining(c, now) < 20000;
  };

  function onBoardMove(from: Key, to: Key) {
    if (game.isOver) {
      rev++;
      return;
    }
    if (game.needsPromotion(from, to)) {
      promotion = { from, to };
      return;
    }
    playUci(from + to);
  }

  function onPromotion(role: Role | undefined) {
    const p = promotion;
    promotion = undefined;
    if (p && role) playUci(p.from + p.to + promoChar[role]);
    else rev++;
  }

  function playUci(uci: string) {
    const mover = game.turn;
    const ply = game.play(uci);
    if (!ply) {
      rev++;
      return;
    }
    if (clock.enabled) {
      if (game.plies.length === 1) clock.start(opposite(mover));
      else clock.press(mover);
    }
    if (game.isOver) {
      clock.stop();
      sounds.end();
    } else if (ply.check) sounds.check();
    else if (ply.capture) sounds.capture();
    else sounds.move();
    if (setup.drehen && !game.isOver) {
      // kurz warten, damit man den Zug noch sieht
      setTimeout(() => (orientation = game.turn), 350);
    }
    rev++;
    autosave(game.isOver);
  }

  function takeback() {
    if (game.plies.length === 0) return;
    game.undo(1);
    if (clock.enabled && game.plies.length > 0) clock.start(game.turn);
    else clock.stop();
    if (setup.drehen) orientation = game.turn;
    rev++;
    autosave();
  }

  function draw() {
    if (game.isOver || game.plies.length === 0) return;
    if (!confirm('Remis vereinbaren?')) return;
    game.agree();
    clock.stop();
    sounds.end();
    rev++;
    autosave(true);
  }

  function resign() {
    if (game.isOver || game.plies.length === 0) return;
    const c = game.turn;
    if (!confirm(`${names[c]} (${c === 'white' ? 'Weiß' : 'Schwarz'}) gibt auf?`)) return;
    game.resign(c);
    clock.stop();
    sounds.end();
    rev++;
    autosave(true);
  }

  const flip = () => (orientation = opposite(orientation));

  function pgnHeaders(): Map<string, string> {
    const o = game.outcome;
    const h = new Map<string, string>([
      ['Event', 'Partie am Brett'],
      ['Date', pgnDate(gameDate)],
      ['White', names.white],
      ['Black', names.black],
      ['Result', o ? (o.winner === 'white' ? '1-0' : o.winner === 'black' ? '0-1' : '1/2-1/2') : '*'],
    ]);
    if (tc.minutes > 0) h.set('TimeControl', `${tc.minutes * 60}+${tc.increment}`);
    if (opening) {
      h.set('ECO', opening.eco);
      h.set('Opening', opening.name);
    }
    return h;
  }

  // ---------- Speichern ----------
  function autosave(sofort = false) {
    clearTimeout(saveTimer);
    if (game.plies.length === 0) return;
    saveTimer = setTimeout(() => void saveNow(), sofort ? 0 : 1500);
  }

  async function saveNow() {
    await saving;
    const h = pgnHeaders();
    const o = game.outcome;
    const stand: SpielStand = {
      startFen: game.startFen,
      moves: game.uciMoves,
      playerColor: 'white',
      level: 0,
      time: tc.id,
      clockWhite: clock.enabled ? Math.round(clock.remaining('white')) : 0,
      clockBlack: clock.enabled ? Math.round(clock.remaining('black')) : 0,
      outcome: o ? { winner: o.winner, reason: o.reason } : undefined,
      weissName: names.white,
      schwarzName: names.black,
      drehen: setup.drehen,
    };
    saveState = 'speichert';
    const p = speichern({
      id: savedId,
      art: 'mensch',
      titel: `${names.white} – ${names.black} (am Brett)`,
      weiss: names.white,
      schwarz: names.black,
      ergebnis: (h.get('Result') ?? '*') as '1-0' | '0-1' | '1/2-1/2' | '*',
      eco: opening?.eco ?? '',
      eroeffnung: opening?.name ?? '',
      datum: gameDate.toISOString().slice(0, 10),
      zuege: Math.ceil(game.plies.length / 2),
      laufend: !o,
      pgn: AnalysisTree.fromMoves(game.startFen, game.uciMoves).toPgn(h),
      stand,
    });
    saving = p.catch(() => {});
    try {
      savedId = (await p).id;
      saveState = 'gespeichert';
      saveError = '';
    } catch (e) {
      saveState = 'fehler';
      saveError = (e as Error).message;
    }
  }

  // Fortsetzen einer gespeicherten Partie
  function fortsetzen(resume: Partie) {
    const st = resume.stand;
    if (!st) return;
    const g = new Game(st.startFen);
    for (const m of st.moves) if (!g.play(m)) break;
    game = g;
    if (clock.enabled) {
      clock.white = st.clockWhite;
      clock.black = st.clockBlack;
      if (!g.isOver && g.plies.length > 0) clock.start(g.turn);
    }
    if (setup.drehen) orientation = g.turn;
    savedId = resume.id;
    saveState = 'gespeichert';
    gameDate = resume.datum ? new Date(resume.datum + 'T12:00:00') : new Date();
  }
  if (resume) fortsetzen(resume);

  let timer: ReturnType<typeof setInterval>;
  onMount(() => {
    timer = setInterval(() => {
      if (!clock.running) return;
      now = performance.now();
      const flagged = clock.flagged(now);
      if (flagged && !game.isOver) {
        clock.stop(now);
        game.flag(flagged);
        sounds.end();
        rev++;
        autosave(true);
      }
    }, 100);
  });
  onDestroy(() => {
    clearInterval(timer);
    if (saveTimer) {
      clearTimeout(saveTimer);
      void saveNow();
    }
  });

  let movesEl: HTMLDivElement | undefined = $state();
  $effect(() => {
    view.plies;
    void tick().then(() => movesEl && (movesEl.scrollTop = movesEl.scrollHeight));
  });

  function onKey(e: KeyboardEvent) {
    if (!active || promotion || (e.target as HTMLElement)?.tagName === 'INPUT') return;
    if (e.key === 'f') flip();
  }
</script>

<svelte:window onkeydown={onKey} />

<main>
  <section class="brett" aria-label="Schachbrett">
    <Board
      fen={view.fen}
      {orientation}
      turnColor={view.turn}
      movableColor={view.outcome ? undefined : view.turn}
      dests={view.dests}
      lastMove={view.lastMove}
      check={view.check}
      showDests={settings.showDests}
      onMove={onBoardMove}
    />
  </section>

  <aside class="panel">
    {#if clock.enabled}
      <div class="uhr gegner" class:laeuft={clock.running === oben} class:knapp={clockLow(oben)}>
        <span>{names[oben]}</span><strong>{clockText(oben)}</strong>
      </div>
    {/if}

    <div class="info">
      <div class="gegnerinfo">
        {names.white} – {names.black} <small>{' · ' + timeControlLabel(tc)}</small>
      </div>
      <!-- Zeilen immer vorhanden (Platz reserviert), damit nichts springt -->
      <p class="eroeffnung fest" title={opening?.nameEn ?? ''}>{#if opening}<span class="eco">{opening.eco}</span> {opening.name}{:else}&nbsp;{/if}</p>
      <p class="status" class:ende={!!view.outcome} role="status" aria-live="polite">{status}</p>
      <p class="speicherstand" class:fehler={saveState === 'fehler'} title={saveError}>
        {saveState === 'speichert' ? 'Wird gespeichert …' : saveState === 'gespeichert' ? '✓ In „Meine Partien“ gespeichert' : saveState === 'fehler' ? 'Speichern fehlgeschlagen: ' + saveError : '\u00a0'}
      </p>
    </div>

    <CapturedPieces fen={view.fen} />

    <div class="notation fest" bind:this={movesEl} aria-label="Notation">
      {#if view.rows.length === 0}
        <p class="leer">Noch keine Züge.</p>
      {:else}
        <table>
          <tbody>
            {#each view.rows as [no, w, b]}
              <tr><td class="nr">{no}.</td><td>{w}</td><td>{b ?? ''}</td></tr>
            {/each}
          </tbody>
        </table>
      {/if}
    </div>

    {#if clock.enabled}
      <div class="uhr ich" class:laeuft={clock.running === unten} class:knapp={clockLow(unten)}>
        <span>{names[unten]}</span><strong>{clockText(unten)}</strong>
      </div>
    {/if}

    <div class="knoepfe">
      <button onclick={onBack}>Neue Partie</button>
      <button onclick={takeback} disabled={view.plies === 0}>Zurücknehmen</button>
      <button onclick={flip} title="Brett drehen (Taste F)">Brett drehen</button>
      <button onclick={draw} disabled={!!view.outcome || view.plies === 0}>Remis</button>
      <button onclick={resign} disabled={!!view.outcome || view.plies === 0}>Aufgeben</button>
      <button class="breit" onclick={() => onAnalyze(game.startFen, game.uciMoves, pgnHeaders())} disabled={view.plies === 0}>Partie analysieren</button>
    </div>
  </aside>
</main>

{#if promotion}
  <PromotionDialog color={view.turn} onPick={onPromotion} />
{/if}
