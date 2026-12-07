<script lang="ts">
  import { onDestroy, onMount, untrack } from 'svelte';
  import { Chessground } from 'chessground';
  import type { Api } from 'chessground/api';
  import type { Key, Piece, Role, Color } from 'chessground/types';
  import { Chess, IllegalSetup } from 'chessops/chess';
  import { INITIAL_FEN, parseFen } from 'chessops/fen';

  interface Props {
    /** Stellung, mit der der Editor startet */
    fen: string;
    orientation: 'white' | 'black';
    onDone: (fen: string) => void;
    onCancel: () => void;
  }
  let { fen: startFen, orientation: startOrientation, onDone, onCancel }: Props = $props();
  const init = untrack(() => ({ fen: startFen, orientation: startOrientation }));

  const ROLES: [Role, string][] = [
    ['king', 'König'],
    ['queen', 'Dame'],
    ['rook', 'Turm'],
    ['bishop', 'Läufer'],
    ['knight', 'Springer'],
    ['pawn', 'Bauer'],
  ];
  const EMPTY_BOARD = '8/8/8/8/8/8/8/8';

  type Werkzeug = 'bewegen' | 'loeschen' | Piece;
  let werkzeug = $state.raw<Werkzeug>('bewegen');
  let board = $state(init.fen.split(' ')[0]);
  let turn = $state<'w' | 'b'>(init.fen.split(' ')[1] === 'b' ? 'b' : 'w');
  let castling = $state({ K: false, Q: false, k: false, q: false });
  let orientation = $state(init.orientation);
  let fenInput = $state('');
  let fenInputFehler = $state('');

  {
    const c = init.fen.split(' ')[2] ?? '-';
    castling = { K: c.includes('K'), Q: c.includes('Q'), k: c.includes('k'), q: c.includes('q') };
  }

  let el: HTMLDivElement;
  let cg: Api | undefined;

  const pieceAt = (b: string, sq: string): string => {
    // Figurenzeichen auf einem Feld aus dem Brett-Teil der FEN
    const rows = b.split('/');
    const rank = 8 - Number(sq[1]);
    const file = sq.charCodeAt(0) - 97;
    let f = 0;
    for (const ch of rows[rank] ?? '') {
      if (/\d/.test(ch)) f += Number(ch);
      else {
        if (f === file) return ch;
        f++;
      }
    }
    return '';
  };

  /** Welche Rochaden sind nach der Figurenstellung überhaupt möglich? */
  const moeglich = $derived({
    K: pieceAt(board, 'e1') === 'K' && pieceAt(board, 'h1') === 'R',
    Q: pieceAt(board, 'e1') === 'K' && pieceAt(board, 'a1') === 'R',
    k: pieceAt(board, 'e8') === 'k' && pieceAt(board, 'h8') === 'r',
    q: pieceAt(board, 'e8') === 'k' && pieceAt(board, 'a8') === 'r',
  });

  const fen = $derived.by(() => {
    const c = (['K', 'Q', 'k', 'q'] as const).filter((k) => castling[k] && moeglich[k]).join('') || '-';
    return `${board} ${turn} ${c} - 0 1`;
  });

  const fehler = $derived.by(() => {
    const setup = parseFen(fen);
    if (setup.isErr) return 'Die Stellung ist nicht lesbar.';
    const pos = Chess.fromSetup(setup.value);
    if (pos.isOk) return '';
    switch (pos.error.message) {
      case IllegalSetup.Empty:
        return 'Das Brett ist leer.';
      case IllegalSetup.Kings:
        return 'Jede Seite braucht genau einen König.';
      case IllegalSetup.PawnsOnBackrank:
        return 'Bauern dürfen nicht auf der ersten oder achten Reihe stehen.';
      case IllegalSetup.OppositeCheck:
        return `${turn === 'w' ? 'Schwarz' : 'Weiß'} steht im Schach, obwohl ${turn === 'w' ? 'Weiß' : 'Schwarz'} am Zug ist.`;
      default:
        return 'Diese Stellung ist nicht erlaubt.';
    }
  });

  const istFigur = (w: Werkzeug): w is Piece => typeof w === 'object';

  function sync() {
    if (cg) board = cg.getFen();
  }

  function setzen(key: Key) {
    if (!cg) return;
    const w = werkzeug;
    if (w === 'bewegen') return;
    const vorhanden = cg.state.pieces.get(key);
    if (w === 'loeschen' || (vorhanden && vorhanden.role === w.role && vorhanden.color === w.color)) {
      cg.setPieces(new Map([[key, undefined]]));
    } else {
      cg.setPieces(new Map([[key, { role: w.role, color: w.color }]]));
    }
    cg.selectSquare(null);
    sync();
  }

  onMount(() => {
    cg = Chessground(el, {
      fen: board,
      orientation,
      coordinates: true,
      animation: { enabled: false },
      highlight: { lastMove: false, check: false },
      premovable: { enabled: false },
      drawable: { enabled: false },
      draggable: { enabled: true, showGhost: true, deleteOnDropOff: true },
      movable: { free: true, color: 'both', showDests: false, rookCastle: false },
      autoCastle: false,
      events: {
        change: sync,
        select: (key) => setzen(key),
      },
    });
  });
  onDestroy(() => cg?.destroy());

  // Im Modus „Setzen“/„Löschen“ sollen Klicks keine Figur aufnehmen
  $effect(() => {
    cg?.set({ movable: { color: werkzeug === 'bewegen' ? 'both' : undefined }, orientation });
  });

  function laden(b: string) {
    board = b;
    cg?.set({ fen: b });
  }

  function startstellung() {
    laden(INITIAL_FEN.split(' ')[0]);
    turn = 'w';
    castling = { K: true, Q: true, k: true, q: true };
  }

  function leer() {
    laden(EMPTY_BOARD);
    castling = { K: false, Q: false, k: false, q: false };
  }

  function fenUebernehmen() {
    const t = fenInput.trim();
    const setup = parseFen(t.includes(' ') ? t : `${t} w - - 0 1`);
    if (setup.isErr) {
      fenInputFehler = 'Die FEN ist nicht lesbar.';
      return;
    }
    fenInputFehler = '';
    const parts = (t.includes(' ') ? t : `${t} w - - 0 1`).split(/\s+/);
    laden(parts[0]);
    turn = parts[1] === 'b' ? 'b' : 'w';
    const c = parts[2] ?? '-';
    castling = { K: c.includes('K'), Q: c.includes('Q'), k: c.includes('k'), q: c.includes('q') };
    fenInput = '';
  }

  /** Figur aus der Leiste aufs Brett ziehen (Maus) oder antippen und dann aufs Feld tippen. */
  function leisteDown(p: Piece, e: PointerEvent) {
    werkzeug = p;
    if (e.pointerType === 'mouse' && e.button === 0 && cg) {
      cg.dragNewPiece({ role: p.role, color: p.color }, e as unknown as MouseEvent, true);
    }
  }

  const gleich = (a: Werkzeug, b: Werkzeug) =>
    a === b || (istFigur(a) && istFigur(b) && a.role === b.role && a.color === b.color);
</script>

<div class="overlay" role="presentation">
  <div
    class="editor"
    role="dialog"
    aria-modal="true"
    aria-labelledby="ed-title"
    tabindex="-1"
    onkeydown={(e) => e.key === 'Escape' && onCancel()}
  >
    <h2 id="ed-title">Stellung aufbauen</h2>
    <div class="inhalt">
      <div class="links">
        {#snippet leiste(color: Color)}
          <div class="leiste cg-wrap" role="toolbar" aria-label={color === 'white' ? 'Weiße Figuren' : 'Schwarze Figuren'}>
            {#each ROLES as [role, name]}
              <button
                class="figur"
                class:aktiv={gleich(werkzeug, { role, color })}
                aria-pressed={gleich(werkzeug, { role, color })}
                title="{name} ({color === 'white' ? 'Weiß' : 'Schwarz'})"
                aria-label="{name} {color === 'white' ? 'Weiß' : 'Schwarz'}"
                onpointerdown={(e) => leisteDown({ role, color }, e)}
              >
                <piece class="{color} {role}"></piece>
              </button>
            {/each}
          </div>
        {/snippet}
        {@render leiste(orientation === 'white' ? 'black' : 'white')}
        <div class="brett-rahmen">
          <div class="cg-wrap" bind:this={el}></div>
        </div>
        {@render leiste(orientation)}
        <div class="werkzeuge" role="group" aria-label="Werkzeug">
          <button class:aktiv={werkzeug === 'bewegen'} aria-pressed={werkzeug === 'bewegen'} onclick={() => (werkzeug = 'bewegen')}
            >✋ Verschieben</button
          >
          <button class:aktiv={werkzeug === 'loeschen'} aria-pressed={werkzeug === 'loeschen'} onclick={() => (werkzeug = 'loeschen')}
            >✕ Entfernen</button
          >
        </div>
        <p class="hinweis">
          {#if istFigur(werkzeug)}
            Tippe auf Felder, um die gewählte Figur zu setzen (nochmal tippen entfernt sie).
          {:else if werkzeug === 'loeschen'}
            Tippe auf Figuren, um sie zu entfernen.
          {:else}
            Figuren auf dem Brett verschieben; vom Brett ziehen entfernt sie. Zum Setzen eine Figur aus der Leiste wählen.
          {/if}
        </p>
      </div>

      <div class="rechts">
        <fieldset>
          <legend>Am Zug</legend>
          <label class="haken"><input type="radio" bind:group={turn} value="w" /> Weiß</label>
          <label class="haken"><input type="radio" bind:group={turn} value="b" /> Schwarz</label>
        </fieldset>
        <fieldset>
          <legend>Rochade möglich</legend>
          <label class="haken" class:aus={!moeglich.K}><input type="checkbox" bind:checked={castling.K} disabled={!moeglich.K} /> Weiß 0-0</label>
          <label class="haken" class:aus={!moeglich.Q}><input type="checkbox" bind:checked={castling.Q} disabled={!moeglich.Q} /> Weiß 0-0-0</label>
          <label class="haken" class:aus={!moeglich.k}><input type="checkbox" bind:checked={castling.k} disabled={!moeglich.k} /> Schwarz 0-0</label>
          <label class="haken" class:aus={!moeglich.q}><input type="checkbox" bind:checked={castling.q} disabled={!moeglich.q} /> Schwarz 0-0-0</label>
        </fieldset>
        <div class="knoepfe2">
          <button onclick={startstellung}>Grundstellung</button>
          <button onclick={leer}>Leeres Brett</button>
          <button onclick={() => (orientation = orientation === 'white' ? 'black' : 'white')}>Brett drehen</button>
        </div>
        <label class="fen">
          FEN
          <input readonly value={fen} aria-label="FEN der Stellung" onfocus={(e) => (e.currentTarget as HTMLInputElement).select()} />
        </label>
        <form
          class="fen-laden"
          onsubmit={(e) => {
            e.preventDefault();
            fenUebernehmen();
          }}
        >
          <input bind:value={fenInput} placeholder="FEN einfügen …" spellcheck="false" aria-label="FEN einfügen" />
          <button disabled={!fenInput.trim()}>Laden</button>
        </form>
        {#if fenInputFehler}<p class="fehler">{fenInputFehler}</p>{/if}
        {#if fehler}<p class="fehler" role="status">{fehler}</p>{/if}
        <div class="aktionen">
          <button class="leise" onclick={onCancel}>Abbrechen</button>
          <button class="haupt" disabled={!!fehler} onclick={() => onDone(fen)}>Analysieren</button>
        </div>
      </div>
    </div>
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
    overflow: auto;
    padding: 0.5rem;
  }
  .editor {
    background: var(--karte);
    color: var(--text);
    border-radius: 12px;
    padding: 0.9rem 1rem 1rem;
    max-width: 980px;
    width: 100%;
    max-height: calc(100vh - 1rem);
    overflow: auto;
  }
  h2 {
    margin: 0 0 0.6rem;
    font-size: 1.15rem;
  }
  .inhalt {
    display: grid;
    grid-template-columns: minmax(0, min(54vh, 520px)) minmax(240px, 1fr);
    gap: 1rem;
    align-items: start;
  }
  @media (max-width: 760px) {
    .inhalt {
      grid-template-columns: minmax(0, 1fr);
    }
  }
  .links {
    display: grid;
    gap: 0.35rem;
  }
  .brett-rahmen {
    aspect-ratio: 1 / 1;
    width: 100%;
    --rb: clamp(14px, 2.4vmin, 22px);
    padding: var(--rb);
    background: var(--rahmen, #3a3732);
    border-radius: 6px;
  }
  .brett-rahmen .cg-wrap {
    width: 100%;
    height: 100%;
  }
  .leiste {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 0.3rem;
    width: 100%;
    height: auto;
  }
  .figur {
    position: relative;
    aspect-ratio: 1 / 1;
    padding: 0;
    border: 2px solid var(--rand);
    border-radius: 8px;
    background: var(--feld);
    touch-action: none;
  }
  .figur.aktiv {
    border-color: var(--akzent);
    background: var(--akzent-hell);
  }
  .figur :global(piece) {
    position: absolute;
    inset: 8%;
    width: 84%;
    height: 84%;
    background-size: cover;
    pointer-events: none;
  }
  .werkzeuge {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.4rem;
  }
  .werkzeuge .aktiv {
    border-color: var(--akzent);
    background: var(--akzent-hell);
    font-weight: 600;
  }
  .hinweis {
    margin: 0;
    color: var(--leise);
    font-size: 0.88rem;
  }
  .rechts {
    display: grid;
    gap: 0.7rem;
  }
  fieldset {
    border: 1px solid var(--rand);
    border-radius: 8px;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.3rem 0.8rem;
    margin: 0;
    padding: 0.4rem 0.7rem 0.6rem;
  }
  legend {
    color: var(--leise);
    padding: 0 0.3rem;
  }
  .haken {
    display: flex;
    gap: 0.4rem;
    align-items: center;
  }
  .haken.aus {
    opacity: 0.5;
  }
  .knoepfe2 {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
  }
  .fen {
    display: grid;
    gap: 0.2rem;
    color: var(--leise);
    font-size: 0.88rem;
  }
  input:not([type]) {
    font: inherit;
    font-size: 0.85rem;
    padding: 0.4rem 0.5rem;
    border: 1px solid var(--rand);
    border-radius: 6px;
    background: var(--feld);
    color: var(--text);
    width: 100%;
    min-width: 0;
  }
  .fen-laden {
    display: flex;
    gap: 0.4rem;
  }
  .fehler {
    color: #c0392b;
    margin: 0;
  }
  .aktionen {
    display: flex;
    justify-content: flex-end;
    gap: 0.5rem;
  }
</style>
