<script lang="ts">
  import { onDestroy, onMount, tick } from 'svelte';
  import { chessgroundDests } from 'chessops/compat';
  import { opposite } from 'chessops/util';
  import type { Role } from 'chessops/types';
  import type { Key } from 'chessground/types';
  import type { DrawShape } from 'chessground/draw';

  import Board from './Board.svelte';
  import CapturedPieces from './CapturedPieces.svelte';
  import NewGameDialog from './NewGameDialog.svelte';
  import PromotionDialog from './PromotionDialog.svelte';
  import Eroeffnungsbuch from './Eroeffnungsbuch.svelte';
  import { Game, germanSan, outcomeText, type Ply } from '../lib/game';
  import { Engine } from '../lib/engine';
  import { Analyzer, type Evaluation } from '../lib/analyzer';
  import EvalBar from './EvalBar.svelte';
  import { chooseMove } from '../lib/ai';
  import { Clock, formatClock } from '../lib/clock';
  import { levelById, timeControlById, timeControlLabel } from '../lib/levels';
  import { loadOpenings, type Openings } from '../lib/openings';
  import { INITIAL_FEN as START_FEN } from 'chessops/fen';
  import type { Settings } from '../lib/settings';
  import { sounds } from '../lib/sound';
  import { settings, persistSettings } from '../lib/store.svelte';
  import { makeSan } from 'chessops/san';
  import { AnalysisTree } from '../lib/tree';
  import { laden, liste, pgnDate, speichern, type Partie, type PartieKopf, type SpielStand } from '../lib/partien';

  const ENGINE_URL = new URL('engine/stockfish-19-lite-single.js', document.baseURI).href;
  const promoChar: Record<string, string> = { queen: 'q', rook: 'r', bishop: 'b', knight: 'n' };

  interface Props {
    onAnalyze: (startFen: string, moves: string[], headers: Map<string, string>) => void;
    active: boolean;
    /** Gespeicherte, laufende Partie, die fortgesetzt werden soll (wird einmal übernommen) */
    resume?: Partie;
    onResumeTaken: () => void;
    /** Stellung aus der Analyse, ab der gegen den Computer weitergespielt wird */
    from?: { startFen: string; moves: string[] };
    onFromTaken: () => void;
  }
  let { onAnalyze, active, resume, onResumeTaken, from, onFromTaken }: Props = $props();

  // Partie-Zustand. Game ist eine normale Klasse; rev zwingt Svelte zum Neuzeichnen.
  let game = $state.raw(new Game());
  let rev = $state(0);
  let playerColor = $state<'white' | 'black'>('white');
  let orientation = $state<'white' | 'black'>('white');
  let clock = $state.raw(new Clock(0, 0));
  let now = $state(performance.now());
  let thinking = $state(false);
  let started = $state(false);
  let showNewGame = $state(location.hash.startsWith('#/analyse') ? false : true);
  let promotion = $state<{ from: Key; to: Key } | undefined>();
  let hintShapes = $state<DrawShape[]>([]);
  /** Zug im Eröffnungsbuch unter der Maus */
  let bookHover = $state<string | undefined>();
  let hintText = $state('');
  let hintBusy = $state(false);
  let engineError = $state('');
  let gen = 0; // erhöht sich bei jedem Abbruch, damit veraltete Engine-Antworten verworfen werden
  let lowTimeWarned = false;
  /** Halbzüge aus der Analyse (werden beim Zurücknehmen nicht angetastet) */
  let basePlies = $state(0);
  /** Wartet auf den Start im Dialog */
  let pendingFrom = $state.raw<{ startFen: string; moves: string[] } | undefined>();
  const fromGame = (f: { startFen: string; moves: string[] }) => {
    const g = new Game(f.startFen);
    for (const m of f.moves) if (!g.play(m)) break;
    return g;
  };
  const ausStellung = $derived.by(() => {
    if (!pendingFrom) return undefined;
    const g = fromGame(pendingFrom);
    const last = g.lastPly;
    const rows = g.moveRows();
    const r = rows[rows.length - 1];
    const nach = last && r ? ` nach ${r[0]}.${r[2] ? ' … ' + r[2] : ' ' + r[1]}` : '';
    return {
      turn: g.turn,
      text: `Es geht mit der Stellung aus der Analyse weiter${nach}. ${g.turn === 'white' ? 'Weiß' : 'Schwarz'} ist am Zug.`,
    };
  });

  // Automatisches Speichern auf dem Server
  let savedId = $state<number | undefined>();
  let saveState = $state<'' | 'speichert' | 'gespeichert' | 'fehler'>('');
  let saveError = $state('');
  let saveTimer: ReturnType<typeof setTimeout> | undefined;
  let saving: Promise<unknown> = Promise.resolve();
  let resumable = $state.raw<PartieKopf | undefined>();

  let engine: Engine | undefined;
  let analyst: Engine | undefined;
  const getEngine = () => (engine ??= new Engine(ENGINE_URL, (m) => (engineError = m)));
  const getAnalyst = () => (analyst ??= new Engine(ENGINE_URL, (m) => (engineError = m)));
  // Eigene Engine für den Bewertungsbalken (stört weder Computerzug noch Tipp)
  let bewerter: Engine | undefined;
  const bewertung = new Analyzer(() => (bewerter ??= new Engine(ENGINE_URL, (m) => (engineError = m))), 16);
  let evaluation = $state<Evaluation | undefined>();

  // ---------- abgeleitete Werte ----------
  let openings = $state.raw<Openings | undefined>();
  loadOpenings()
    .then((o) => (openings = o))
    .catch(() => {});
  /** Name der gerade gespielten Eröffnung (letzte benannte Stellung der Partie). */
  const opening = $derived.by(() => {
    rev;
    if (!openings || game.startFen !== START_FEN) return undefined;
    return openings.forLine([game.startFen, ...game.plies.map((p) => p.fenAfter)]);
  });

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
  const level = $derived(levelById(settings.level));
  const tc = $derived(timeControlById(settings.time));
  const myTurn = $derived(started && !view.outcome && view.turn === playerColor && !thinking);
  const status = $derived(
    engineError
      ? 'Fehler: ' + engineError
      : view.outcome
        ? outcomeText(view.outcome)
        : !started
          ? 'Neue Partie starten'
          : thinking
            ? 'Der Computer denkt …'
            : view.turn === playerColor
              ? view.check
                ? 'Schach! Du bist am Zug.'
                : 'Du bist am Zug.'
              : '…',
  );
  /** Farbe, die den i-ten Halbzug der Partie gemacht hat. */
  const moverOf = (i: number): 'white' | 'black' => {
    const first = game.startFen.split(' ')[1] === 'b' ? 'black' : 'white';
    return i % 2 === 0 ? first : opposite(first);
  };
  const playerPlies = $derived.by(() => {
    rev;
    return game.plies.filter((_, i) => i >= basePlies && moverOf(i) === playerColor).length;
  });

  const clockText = (c: 'white' | 'black') => {
    now;
    rev;
    return formatClock(clock.remaining(c, now));
  };
  const clockLow = (c: 'white' | 'black') => {
    now;
    return clock.enabled && clock.remaining(c, now) < 20000;
  };

  // ---------- Bewertungsbalken ----------
  // Bewertet die Stellung, solange der Computer nicht rechnet; der alte Wert bleibt bis zum neuen stehen.
  const endeFuerBalken = $derived(
    view.outcome ? (view.outcome.winner === 'white' ? 'white' : view.outcome.winner === 'black' ? 'black' : 'remis') : undefined,
  ) as 'white' | 'black' | 'remis' | undefined;
  $effect(() => {
    const fen = view.fen;
    if (!active || !started || !settings.evalBarPlay || thinking || view.outcome) {
      bewertung.stop();
      bewerter?.stop();
      return;
    }
    void bewertung.analyze(fen, (e) => {
      if (e.fen === game.fen) evaluation = e;
    });
  });

  // ---------- Partie-Ablauf ----------
  function startGame(s: Settings) {
    Object.assign(settings, s);
    persistSettings();
    gen++;
    engine?.stop();
    playerColor = s.color === 'random' ? (Math.random() < 0.5 ? 'white' : 'black') : s.color;
    orientation = playerColor;
    game = pendingFrom ? fromGame(pendingFrom) : new Game();
    basePlies = game.plies.length;
    pendingFrom = undefined;
    const t = timeControlById(s.time);
    clock = new Clock(t.minutes * 60000, t.increment * 1000);
    lowTimeWarned = false;
    thinking = false;
    hintShapes = [];
    hintText = '';
    started = true;
    showNewGame = false;
    savedId = undefined;
    saveState = '';
    resumable = undefined;
    gameDate = new Date();
    evaluation = undefined;
    rev++;
    void getEngine().newGame();
    if (game.turn !== playerColor) void engineTurn();
  }

  function onBoardMove(from: Key, to: Key) {
    if (!myTurn) {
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

  function playUci(uci: string): Ply | undefined {
    bookHover = undefined;
    const mover = game.turn;
    const ply = game.play(uci);
    if (!ply) {
      rev++;
      return undefined;
    }
    if (clock.enabled) {
      if (game.plies.length === 1) clock.start(opposite(mover));
      else clock.press(mover);
    }
    hintShapes = [];
    hintText = '';
    if (game.isOver) {
      clock.stop();
      sounds.end();
    } else if (ply.check) sounds.check();
    else if (ply.capture) sounds.capture();
    else sounds.move();
    rev++;
    autosave(game.isOver);
    if (!game.isOver && game.turn !== playerColor) void engineTurn();
    return ply;
  }

  async function engineTurn() {
    const myGen = ++gen;
    thinking = true;
    try {
      const move = await chooseMove(getEngine(), game, {
        level,
        remainingMs: clock.enabled ? clock.remaining(game.turn) : 0,
      });
      if (myGen !== gen) return;
      thinking = false;
      if (move) playUci(move);
    } catch (e) {
      if (myGen === gen) {
        thinking = false;
        engineError = String(e);
      }
    }
  }

  function takeback() {
    if (!started || playerPlies === 0) return;
    if (thinking) {
      gen++;
      engine?.stop();
      thinking = false;
    }
    // Bis zum letzten eigenen Zug zurück (inklusive)
    let n = 0;
    const plies = game.plies.length;
    for (let i = plies - 1; i >= basePlies; i--) {
      n++;
      if (moverOf(i) === playerColor) break;
    }
    game.undo(n);
    hintShapes = [];
    hintText = '';
    if (clock.enabled && game.plies.length > 0) clock.start(game.turn);
    else clock.stop();
    rev++;
    autosave();
    if (game.turn !== playerColor) void engineTurn();
  }

  async function hint() {
    if (!myTurn || hintBusy) return;
    hintBusy = true;
    const myGen = gen;
    const plies = game.plies.length;
    try {
      const a = getAnalyst();
      await a.setOptions({ UCI_LimitStrength: false, 'Skill Level': 20, MultiPV: 1 });
      const res = await a.search({ fen: game.startFen, moves: game.uciMoves, movetime: 1000 });
      if (myGen !== gen || plies !== game.plies.length || !res.bestmove) return;
      const move = game.parse(res.bestmove);
      if (!move) return;
      hintShapes = [{ orig: res.bestmove.slice(0, 2) as Key, dest: res.bestmove.slice(2, 4) as Key, brush: 'green' }];
      hintText = germanSan(makeSan(game.pos, move));
    } finally {
      hintBusy = false;
    }
  }

  function resign() {
    if (!started || view.outcome) return;
    if (!confirm('Partie wirklich aufgeben?')) return;
    gen++;
    engine?.stop();
    thinking = false;
    game.resign(playerColor);
    clock.stop();
    sounds.end();
    rev++;
    autosave(true);
  }

  function flip() {
    orientation = orientation === 'white' ? 'black' : 'white';
  }

  let gameDate = new Date();
  function pgnHeaders(): Map<string, string> {
    const me = 'Du';
    const pc = 'Computer (Stufe ' + level.id + ')';
    const o = view.outcome;
    const h = new Map<string, string>([
      ['Event', basePlies || game.startFen !== START_FEN ? 'Partie gegen den Computer (ab Stellung)' : 'Partie gegen den Computer'],
      ['Date', pgnDate(gameDate)],
      ['White', playerColor === 'white' ? me : pc],
      ['Black', playerColor === 'white' ? pc : me],
      ['Result', o ? (o.winner === 'white' ? '1-0' : o.winner === 'black' ? '0-1' : '1/2-1/2') : '*'],
    ]);
    if (tc.minutes > 0) h.set('TimeControl', `${tc.minutes * 60}+${tc.increment}`);
    if (opening) {
      h.set('ECO', opening.eco);
      h.set('Opening', opening.name);
    }
    return h;
  }

  function analyze() {
    onAnalyze(game.startFen, game.uciMoves, pgnHeaders());
  }

  // ---------- Speichern und Fortsetzen ----------
  function autosave(now = false) {
    clearTimeout(saveTimer);
    if (!started || game.plies.length === 0) return;
    saveTimer = setTimeout(() => void saveNow(), now ? 0 : 1500);
  }

  async function saveNow() {
    await saving; // nacheinander, damit die erste Anfrage die id liefert
    const h = pgnHeaders();
    const o = game.outcome;
    const stand: SpielStand = {
      startFen: game.startFen,
      moves: game.uciMoves,
      playerColor,
      level: level.id,
      time: tc.id,
      clockWhite: clock.enabled ? Math.round(clock.remaining('white')) : 0,
      clockBlack: clock.enabled ? Math.round(clock.remaining('black')) : 0,
      outcome: o ? { winner: o.winner, reason: o.reason } : undefined,
      basePlies: basePlies || undefined,
    };
    saveState = 'speichert';
    const p = speichern({
      id: savedId,
      art: 'spiel',
      titel: `Gegen Computer Stufe ${level.id}, ${playerColor === 'white' ? 'Weiß' : 'Schwarz'}, ${timeControlLabel(tc)}${basePlies || game.startFen !== START_FEN ? ' (ab Stellung)' : ''}`,
      weiss: h.get('White') ?? '',
      schwarz: h.get('Black') ?? '',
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
      const r = await p;
      savedId = r.id;
      saveState = 'gespeichert';
      saveError = '';
    } catch (e) {
      saveState = 'fehler';
      saveError = (e as Error).message;
    }
  }

  function resumeGame(p: Partie) {
    const st = p.stand;
    if (!st) return;
    gen++;
    engine?.stop();
    const g = new Game(st.startFen);
    for (const m of st.moves) if (!g.play(m)) break;
    settings.level = st.level;
    settings.time = st.time;
    persistSettings();
    playerColor = st.playerColor;
    orientation = st.playerColor;
    game = g;
    basePlies = st.basePlies ?? 0;
    pendingFrom = undefined;
    const t = timeControlById(st.time);
    clock = new Clock(t.minutes * 60000, t.increment * 1000);
    if (clock.enabled) {
      clock.white = st.clockWhite;
      clock.black = st.clockBlack;
      if (!g.isOver && g.plies.length > 0) clock.start(g.turn);
    }
    gameDate = p.datum ? new Date(p.datum + 'T12:00:00') : new Date();
    lowTimeWarned = false;
    thinking = false;
    hintShapes = [];
    hintText = '';
    started = true;
    showNewGame = false;
    savedId = p.id;
    saveState = 'gespeichert';
    resumable = undefined;
    evaluation = undefined;
    rev++;
    void getEngine().newGame();
    if (!g.isOver && g.turn !== playerColor) void engineTurn();
  }

  $effect(() => {
    if (from) {
      pendingFrom = from;
      showNewGame = true;
      onFromTaken();
    }
  });

  $effect(() => {
    if (resume) {
      resumeGame(resume);
      onResumeTaken();
    }
  });

  async function resumeLatest() {
    if (!resumable) return;
    try {
      resumeGame(await laden(resumable.id));
    } catch (e) {
      saveState = 'fehler';
      saveError = (e as Error).message;
    }
  }

  onMount(() => {
    // Beim Öffnen: zuletzt laufende Partie zum Fortsetzen anbieten
    liste({ laufend: true, art: 'spiel' })
      .then((l) => {
        if (!started) resumable = l.partien[0];
      })
      .catch(() => {});
  });

  // Uhr und Zeitüberschreitung
  let timer: ReturnType<typeof setInterval>;
  onMount(() => {
    timer = setInterval(() => {
      if (!clock.running) return;
      now = performance.now();
      const flagged = clock.flagged(now);
      if (flagged && !game.isOver) {
        gen++;
        engine?.stop();
        thinking = false;
        clock.stop(now);
        game.flag(flagged);
        sounds.end();
        rev++;
        autosave(true);
      } else if (clock.running === playerColor && clock.remaining(playerColor, now) < 10000 && !lowTimeWarned) {
        lowTimeWarned = true;
        sounds.lowTime();
      }
    }, 100);
  });
  onDestroy(() => {
    bewertung.stop();
    bewerter?.terminate();
    clearInterval(timer);
    clearTimeout(saveTimer);
    engine?.terminate();
    analyst?.terminate();
  });

  // Notation automatisch nach unten scrollen
  let movesEl: HTMLDivElement | undefined = $state();
  $effect(() => {
    view.plies;
    void tick().then(() => movesEl && (movesEl.scrollTop = movesEl.scrollHeight));
  });

  function onKey(e: KeyboardEvent) {
    if (!active || showNewGame || promotion || (e.target as HTMLElement)?.tagName === 'INPUT') return;
    if (e.key === 'f') flip();
  }

</script>

<svelte:window onkeydown={onKey} />

<main>
  <section class="brett brett-zeile" aria-label="Schachbrett">
    {#if settings.evalBarPlay && started}
      <EvalBar {evaluation} {orientation} ende={endeFuerBalken} />
    {/if}
    <div class="brett-innen">
    <Board
      fen={view.fen}
      {orientation}
      turnColor={view.turn}
      movableColor={myTurn ? playerColor : undefined}
      dests={view.dests}
      lastMove={view.lastMove}
      check={view.check}
      showDests={settings.showDests}
      shapes={bookHover && settings.bookOpenPlay ? [{ orig: bookHover.slice(0, 2) as Key, dest: bookHover.slice(2, 4) as Key, brush: 'blue' }] : hintShapes}
      onMove={onBoardMove}
    />
    </div>
  </section>

  <aside class="panel">
    {#if clock.enabled && started}
      <div class="uhr gegner" class:laeuft={clock.running === opposite(playerColor)} class:knapp={clockLow(opposite(playerColor))}>
        <span>Computer</span><strong>{clockText(opposite(playerColor))}</strong>
      </div>
    {/if}

    <div class="info">
      <div class="gegnerinfo">
        Computer · Stufe {level.id} <small>({level.name}, {level.elo})</small>
        {#if started}<small> · {timeControlLabel(tc)}</small>{/if}
      </div>
      <button
        class="eroeffnung buchknopf"
        class:offen={settings.bookOpenPlay}
        aria-expanded={settings.bookOpenPlay}
        title={settings.bookOpenPlay ? 'Eröffnungsbuch ausblenden' : 'Eröffnungsbuch einblenden'}
        onclick={() => {
          settings.bookOpenPlay = !settings.bookOpenPlay;
          persistSettings();
        }}
      >
        <span aria-hidden="true">📖</span>
        {#if opening}<span class="eco">{opening.eco}</span> <span class="name" title={opening.nameEn}>{opening.name}</span
          >{:else}<span class="name leise">Eröffnungsbuch</span>{/if}
        <span class="pfeil" aria-hidden="true">{settings.bookOpenPlay ? '▴' : '▾'}</span>
      </button>
      <p class="status" class:ende={!!view.outcome} role="status" aria-live="polite">{status}</p>
      <!-- Zeilen immer vorhanden (Platz reserviert), damit nichts springt -->
      <p class="tipp" class:leer={!hintText}>{#if hintText}Tipp: <strong>{hintText}</strong>{:else}&nbsp;{/if}</p>
      <p class="speicherstand" class:fehler={saveState === 'fehler'} title={saveError}>
        {saveState === 'speichert' ? 'Wird gespeichert …' : saveState === 'gespeichert' ? '✓ In „Meine Partien“ gespeichert' : saveState === 'fehler' ? 'Speichern fehlgeschlagen: ' + saveError : '\u00a0'}
      </p>
    </div>

    {#if settings.bookOpenPlay}
      <Eroeffnungsbuch
        fen={view.fen}
        {active}
        onPlay={(uci) => {
          if (myTurn) playUci(uci);
        }}
        onHover={(u) => (bookHover = u)}
      />
    {/if}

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

    {#if clock.enabled && started}
      <div class="uhr ich" class:laeuft={clock.running === playerColor} class:knapp={clockLow(playerColor)}>
        <span>Du ({playerColor === 'white' ? 'Weiß' : 'Schwarz'})</span><strong>{clockText(playerColor)}</strong>
      </div>
    {/if}

    <div class="knoepfe">
      <button onclick={() => (showNewGame = true)}>Neue Partie</button>
      <button onclick={takeback} disabled={!started || playerPlies === 0}>Zurücknehmen</button>
      <button onclick={hint} disabled={!myTurn || hintBusy}>{hintBusy ? 'Denke …' : 'Tipp'}</button>
      <button onclick={flip} title="Brett drehen (Taste F)">Brett drehen</button>
      <button onclick={resign} disabled={!started || !!view.outcome}>Aufgeben</button>
      <button class="breit" onclick={analyze} disabled={!started || view.plies === 0}>Partie analysieren</button>
    </div>

  </aside>
</main>

{#if showNewGame}
  {#key pendingFrom}
  <NewGameDialog
    {settings}
    canCancel={started || !!pendingFrom}
    onStart={startGame}
    onCancel={() => {
      showNewGame = false;
      pendingFrom = undefined;
    }}
    {resumable}
    onResume={resumeLatest}
    {ausStellung}
  />
  {/key}
{/if}
{#if promotion}
  <PromotionDialog color={playerColor} onPick={onPromotion} />
{/if}
