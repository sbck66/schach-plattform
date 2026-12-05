<script lang="ts">
  import { onDestroy, onMount, tick } from 'svelte';
  import { chessgroundDests } from 'chessops/compat';
  import { opposite } from 'chessops/util';
  import type { Role } from 'chessops/types';
  import type { Key } from 'chessground/types';
  import type { DrawShape } from 'chessground/draw';

  import Board from './components/Board.svelte';
  import NewGameDialog from './components/NewGameDialog.svelte';
  import PromotionDialog from './components/PromotionDialog.svelte';
  import AboutDialog from './components/AboutDialog.svelte';
  import { Game, germanSan, outcomeText, type Ply } from './lib/game';
  import { Engine } from './lib/engine';
  import { chooseMove } from './lib/ai';
  import { Clock, formatClock } from './lib/clock';
  import { levelById, timeControlById } from './lib/levels';
  import { loadSettings, saveSettings, BOARD_THEMES, type Settings } from './lib/settings';
  import { sounds, setSound } from './lib/sound';
  import { makeSan } from 'chessops/san';

  const ENGINE_URL = new URL('engine/stockfish-19-lite-single.js', document.baseURI).href;
  const promoChar: Record<string, string> = { queen: 'q', rook: 'r', bishop: 'b', knight: 'n' };

  let settings = $state<Settings>(loadSettings());
  // svelte-ignore state_referenced_locally
  setSound(settings.sound);

  // Partie-Zustand. Game ist eine normale Klasse; rev zwingt Svelte zum Neuzeichnen.
  let game = $state.raw(new Game());
  let rev = $state(0);
  let playerColor = $state<'white' | 'black'>('white');
  let orientation = $state<'white' | 'black'>('white');
  let clock = $state.raw(new Clock(0, 0));
  let now = $state(performance.now());
  let thinking = $state(false);
  let started = $state(false);
  let showNewGame = $state(true);
  let showAbout = $state(false);
  let promotion = $state<{ from: Key; to: Key } | undefined>();
  let hintShapes = $state<DrawShape[]>([]);
  let hintText = $state('');
  let hintBusy = $state(false);
  let engineError = $state('');
  let gen = 0; // erhöht sich bei jedem Abbruch, damit veraltete Engine-Antworten verworfen werden
  let lowTimeWarned = false;

  let engine: Engine | undefined;
  let analyst: Engine | undefined;
  const getEngine = () => (engine ??= new Engine(ENGINE_URL, (m) => (engineError = m)));
  const getAnalyst = () => (analyst ??= new Engine(ENGINE_URL, (m) => (engineError = m)));

  // ---------- abgeleitete Werte ----------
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
    return game.plies.filter((_, i) => moverOf(i) === playerColor).length;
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

  // ---------- Partie-Ablauf ----------
  function startGame(s: Settings) {
    settings = s;
    saveSettings(s);
    gen++;
    engine?.stop();
    playerColor = s.color === 'random' ? (Math.random() < 0.5 ? 'white' : 'black') : s.color;
    orientation = playerColor;
    game = new Game();
    const t = timeControlById(s.time);
    clock = new Clock(t.minutes * 60000, t.increment * 1000);
    lowTimeWarned = false;
    thinking = false;
    hintShapes = [];
    hintText = '';
    started = true;
    showNewGame = false;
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
    for (let i = plies - 1; i >= 0; i--) {
      n++;
      if (moverOf(i) === playerColor) break;
    }
    game.undo(n);
    hintShapes = [];
    hintText = '';
    if (clock.enabled && game.plies.length > 0) clock.start(game.turn);
    else clock.stop();
    rev++;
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
  }

  function flip() {
    orientation = orientation === 'white' ? 'black' : 'white';
  }

  function toggleSound() {
    settings.sound = !settings.sound;
    // svelte-ignore state_referenced_locally
  setSound(settings.sound);
    saveSettings(settings);
  }

  function setTheme(id: string) {
    settings.board = id;
    saveSettings(settings);
  }

  function toggleDests() {
    settings.showDests = !settings.showDests;
    saveSettings(settings);
  }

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
      } else if (clock.running === playerColor && clock.remaining(playerColor, now) < 10000 && !lowTimeWarned) {
        lowTimeWarned = true;
        sounds.lowTime();
      }
    }, 100);
  });
  onDestroy(() => {
    clearInterval(timer);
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
    if (showNewGame || promotion || showAbout || (e.target as HTMLElement)?.tagName === 'INPUT') return;
    if (e.key === 'f') flip();
  }

  const theme = $derived(BOARD_THEMES.find((t) => t.id === settings.board) ?? BOARD_THEMES[0]);
</script>

<svelte:window onkeydown={onKey} />

<div class="seite" style="--feld-hell:{theme.light};--feld-dunkel:{theme.dark}">
  <header>
    <a class="logo" href="./">&#9822; Schach</a>
    <nav aria-label="Bereiche">
      <span class="aktiv">Spielen</span>
      <span class="bald" title="Kommt in Version 0.3">Analyse</span>
      <span class="bald" title="Kommt in Version 0.4">Eröffnungen</span>
    </nav>
  </header>

  <main>
    <section class="brett" aria-label="Schachbrett">
      <Board
        fen={view.fen}
        {orientation}
        turnColor={view.turn}
        movableColor={myTurn ? playerColor : undefined}
        dests={view.dests}
        lastMove={view.lastMove}
        check={view.check}
        showDests={settings.showDests}
        shapes={hintShapes}
        onMove={onBoardMove}
      />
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
          {#if started}<small> · {tc.name}</small>{/if}
        </div>
        <p class="status" class:ende={!!view.outcome} role="status" aria-live="polite">{status}</p>
        {#if hintText}<p class="tipp">Tipp: <strong>{hintText}</strong></p>{/if}
      </div>

      <div class="notation" bind:this={movesEl} aria-label="Notation">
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
      </div>

      <details class="optionen">
        <summary>Einstellungen</summary>
        <label class="zeile"><input type="checkbox" checked={settings.sound} onchange={toggleSound} /> Töne</label>
        <label class="zeile"><input type="checkbox" checked={settings.showDests} onchange={toggleDests} /> Mögliche Züge anzeigen</label>
        <div class="themen" role="radiogroup" aria-label="Brettfarbe">
          {#each BOARD_THEMES as t}
            <button
              class="thema"
              class:aktiv={settings.board === t.id}
              role="radio"
              aria-checked={settings.board === t.id}
              title={t.name}
              aria-label={t.name}
              style="background:linear-gradient(135deg,{t.light} 50%,{t.dark} 50%)"
              onclick={() => setTheme(t.id)}
            ></button>
          {/each}
        </div>
      </details>
    </aside>
  </main>

  <footer>
    <button class="link" onclick={() => (showAbout = true)}>Über diese Seite</button>
  </footer>
</div>

{#if showNewGame}
  <NewGameDialog {settings} canCancel={started} onStart={startGame} onCancel={() => (showNewGame = false)} />
{/if}
{#if promotion}
  <PromotionDialog color={playerColor} onPick={onPromotion} />
{/if}
{#if showAbout}
  <AboutDialog onClose={() => (showAbout = false)} />
{/if}
