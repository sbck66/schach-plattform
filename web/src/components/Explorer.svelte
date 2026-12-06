<script lang="ts">
  import { scrollWithin } from '../lib/scroll';
  import { onMount, tick } from 'svelte';
  import { chessgroundDests } from 'chessops/compat';
  import { parseSquare, parseUci } from 'chessops/util';
  import { makeSan, parseSan } from 'chessops/san';
  import { INITIAL_FEN } from 'chessops/fen';
  import type { Role, NormalMove } from 'chessops/types';
  import type { Key } from 'chessground/types';
  import type { DrawShape } from 'chessground/draw';

  import Board from './Board.svelte';
  import PromotionDialog from './PromotionDialog.svelte';
  import { AnalysisTree, positionFromFen, type TreeNode } from '../lib/tree';
  import { germanSan } from '../lib/game';
  import { loadOpenings, type Opening, type Openings } from '../lib/openings';
  import { fetchMoves, formatCount, games, percentages, type ExplorerResult, type Source } from '../lib/explorer';
  import { sounds } from '../lib/sound';
  import { settings, persistSettings } from '../lib/store.svelte';

  interface Props {
    active: boolean;
    onAnalyze: (startFen: string, moves: string[], headers: Map<string, string>) => void;
  }
  let { active, onAnalyze }: Props = $props();

  const STORE_KEY = 'schach.eroeffnungen.v1';
  const promoChar: Record<string, string> = { queen: 'q', rook: 'r', bishop: 'b', knight: 'n' };

  let tree = $state.raw(new AnalysisTree());
  let currentId = $state(0);
  let rev = $state(0);
  let orientation = $state<'white' | 'black'>('white');
  let promotion = $state<{ from: Key; to: Key } | undefined>();
  let openings = $state.raw<Openings | undefined>();
  let result = $state.raw<ExplorerResult | undefined>();
  let loading = $state(false);
  let error = $state('');
  let hover = $state<string | undefined>();
  let query = $state('');

  const current = $derived.by(() => {
    rev;
    return tree.node(currentId) ?? tree.root;
  });

  const view = $derived.by(() => {
    rev;
    const pos = positionFromFen(current.fen);
    return {
      fen: current.fen,
      turn: pos.turn,
      dests: chessgroundDests(pos) as Map<Key, Key[]>,
      lastMove: current.from ? ([current.from, current.to] as [Key, Key]) : undefined,
      check: current.check,
    };
  });

  /** Gespielte Züge bis zur aktuellen Stellung plus die Fortsetzung, zu der man vorwärts gehen kann. */
  const line = $derived.by(() => {
    rev;
    const end = tree.lineEnd(current);
    return tree.path(end).map((n) => ({
      node: n,
      label: germanSan(n.san ?? ''),
      number: n.ply % 2 === 1 ? `${Math.ceil(n.ply / 2)}.` : '',
      after: n.ply > current.ply,
    }));
  });

  const opening = $derived.by((): Opening | undefined => {
    rev;
    if (!openings) return undefined;
    return openings.forLine([tree.root, ...tree.path(current)].map((n) => n.fen));
  });

  const rows = $derived.by(() => {
    const r = result;
    if (!r) return [];
    const pos = positionFromFen(current.fen);
    return r.moves.flatMap((m) => {
      const mv = parseUci(m.uci) as NormalMove | undefined;
      if (!mv) return [];
      // Rochade kommt als e1g1; chessops erwartet König schlägt Turm.
      const legal = AnalysisTree.normalize(pos, mv);
      if (!legal) return [];
      const n = games(m);
      return [{ ...m, san: germanSan(makeSan(pos, legal)), games: n, share: r.total ? (100 * n) / r.total : 0, pct: percentages(m) }];
    });
  });

  const totalPct = $derived(result ? percentages(rows.reduce((a, m) => ({ white: a.white + m.white, draws: a.draws + m.draws, black: a.black + m.black }), { white: 0, draws: 0, black: 0 })) : [0, 0, 0]);

  const shapes = $derived.by((): DrawShape[] => {
    const top = hover ? rows.filter((r) => r.uci === hover) : rows.slice(0, 3);
    return top.map((r, i) => ({
      orig: r.uci.slice(0, 2) as Key,
      dest: r.uci.slice(2, 4) as Key,
      brush: hover || i === 0 ? 'blue' : 'paleBlue',
    }));
  });

  const results = $derived(openings && query.trim().length >= 2 ? openings.search(query) : []);

  // ---------- Daten laden ----------
  let ctrl: AbortController | undefined;
  $effect(() => {
    const fen = current.fen;
    const src = settings.explorerSource;
    if (!active) return;
    ctrl?.abort();
    ctrl = new AbortController();
    const mine = ctrl;
    loading = true;
    error = '';
    const timer = setTimeout(() => {
      fetchMoves(fen, src, mine.signal)
        .then((r) => {
          if (mine === ctrl) result = r;
        })
        .catch((e: unknown) => {
          if (mine === ctrl && (e as Error).name !== 'AbortError') {
            error = 'Die Zugstatistik konnte nicht geladen werden.';
            result = undefined;
          }
        })
        .finally(() => {
          if (mine === ctrl) loading = false;
        });
    }, 60);
    return () => clearTimeout(timer);
  });

  function setSource(s: Source) {
    settings.explorerSource = s;
    persistSettings();
  }

  // ---------- Navigation ----------
  function goto(n: TreeNode | undefined) {
    if (!n) return;
    currentId = n.id;
    hover = undefined;
    save();
  }
  const prev = () => goto(current.parent);
  const next = () => goto(current.children[0]);
  const first = () => goto(tree.root);
  const last = () => goto(tree.lineEnd(current));
  const flip = () => (orientation = orientation === 'white' ? 'black' : 'white');

  function onKey(e: KeyboardEvent) {
    if (!active || promotion) return;
    const tag = (e.target as HTMLElement)?.tagName;
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
    const map: Record<string, () => void> = { ArrowLeft: prev, ArrowRight: next, ArrowUp: first, Home: first, ArrowDown: last, End: last, f: flip };
    const fn = map[e.key];
    if (fn) {
      e.preventDefault();
      fn();
    }
  }

  // ---------- Züge ----------
  function onBoardMove(from: Key, to: Key) {
    const pos = positionFromFen(current.fen);
    const sq = parseSquare(from);
    const piece = sq === undefined ? undefined : pos.board.get(sq);
    if (piece?.role === 'pawn' && (to[1] === '8' || to[1] === '1')) {
      promotion = { from, to };
      return;
    }
    play(from + to);
  }

  function onPromotion(role: Role | undefined) {
    const p = promotion;
    promotion = undefined;
    if (p && role) play(p.from + p.to + promoChar[role]);
    else rev++;
  }

  /** Spielt einen Zug; eine abweichende Fortsetzung ersetzt die bisherige. */
  function play(uci: string) {
    const n = tree.addMove(current, uci);
    if (!n) {
      rev++;
      return;
    }
    // Nur eine Linie behalten: andere Fortsetzungen ab hier verwerfen.
    const parent = n.parent!;
    for (const c of [...parent.children]) if (c !== n) tree.remove(c);
    if (n.check) sounds.check();
    else sounds.move();
    currentId = n.id;
    hover = undefined;
    rev++;
    save();
  }

  function loadLine(san: string) {
    const t = new AnalysisTree();
    let n = t.root;
    for (const s of san.split(' ')) {
      const pos = positionFromFen(n.fen);
      const m = parseSan(pos, s);
      const c = m && 'from' in m ? t.addMove(n, uciOf(m)) : undefined;
      if (!c) break;
      n = c;
    }
    tree = t;
    currentId = n.id;
    query = '';
    rev++;
    save();
  }

  function uciOf(m: NormalMove): string {
    const sq = (i: number) => 'abcdefgh'[i % 8] + String(Math.floor(i / 8) + 1);
    return sq(m.from) + sq(m.to) + (m.promotion ? promoChar[m.promotion] : '');
  }

  function reset() {
    tree = new AnalysisTree();
    currentId = 0;
    rev++;
    save();
  }

  function toAnalysis() {
    const ucis = tree.path(tree.lineEnd(current)).map((n) => n.uci!);
    const h = new Map<string, string>();
    if (opening) {
      h.set('ECO', opening.eco);
      h.set('Opening', opening.name);
    }
    onAnalyze(INITIAL_FEN, ucis, h);
  }

  // ---------- Speichern ----------
  function save() {
    try {
      const ucis = tree.path(tree.lineEnd(current)).map((n) => n.uci);
      localStorage.setItem(STORE_KEY, JSON.stringify({ ucis, ply: current.ply }));
    } catch {
      /* ohne Speichern weiter */
    }
  }

  onMount(() => {
    loadOpenings()
      .then((o) => (openings = o))
      .catch(() => (openings = undefined));
    try {
      const s = JSON.parse(localStorage.getItem(STORE_KEY) ?? 'null') as { ucis: string[]; ply: number } | null;
      if (s?.ucis?.length) {
        const t = AnalysisTree.fromMoves(INITIAL_FEN, s.ucis);
        const path = t.path(t.lineEnd(t.root));
        tree = t;
        currentId = (path[Math.min(s.ply, path.length) - 1] ?? t.root).id;
        rev++;
      }
    } catch {
      /* gespeicherte Linie unlesbar */
    }
  });

  let lineEl: HTMLDivElement | undefined = $state();
  $effect(() => {
    currentId;
    void tick().then(() => scrollWithin(lineEl, lineEl?.querySelector('.zug.aktuell') as HTMLElement | null));
  });
</script>

<svelte:window onkeydown={onKey} />

<main class="eroeffnungen">
  <section class="brett" aria-label="Brett">
    <Board
      fen={view.fen}
      {orientation}
      turnColor={view.turn}
      movableColor={view.turn}
      dests={view.dests}
      lastMove={view.lastMove}
      check={view.check}
      showDests={settings.showDests}
      {shapes}
      onMove={onBoardMove}
    />
  </section>

  <aside class="panel">
    <div class="name" aria-live="polite">
      {#if opening}
        <span class="eco">{opening.eco}</span>
        <strong title={opening.nameEn}>{opening.name}</strong>
      {:else if current === tree.root}
        <strong>Ausgangsstellung</strong>
      {:else}
        <strong class="leise">Keine benannte Eröffnung</strong>
      {/if}
    </div>

    <div class="linie" bind:this={lineEl} aria-label="Zugfolge">
      <button class="zug start" class:aktuell={current === tree.root} onclick={first} title="Zur Ausgangsstellung">Start</button>
      {#each line as m}
        {#if m.number}<span class="nummer">{m.number}</span>{/if}<button
          class="zug"
          class:danach={m.after}
          class:aktuell={m.node.id === current.id}
          onclick={() => goto(m.node)}>{m.label}</button
        >
      {/each}
    </div>

    <div class="quelle" role="radiogroup" aria-label="Datenbasis">
      <button role="radio" aria-checked={settings.explorerSource === 'meister'} class:aktiv={settings.explorerSource === 'meister'} onclick={() => setSource('meister')}>Meisterpartien</button>
      <button role="radio" aria-checked={settings.explorerSource === 'online'} class:aktiv={settings.explorerSource === 'online'} onclick={() => setSource('online')}>Online-Partien</button>
    </div>

    <div class="statistik" class:laedt={loading} aria-busy={loading}>
      {#if error}
        <p class="hinweis">{error}</p>
      {:else if result && result.daten === null}
        <p class="hinweis">Die Partiedatenbank ist noch nicht eingespielt. Eröffnungsnamen funktionieren trotzdem.</p>
      {:else if result && rows.length === 0}
        <p class="hinweis">Zu dieser Stellung gibt es in der {settings.explorerSource === 'meister' ? 'Meister' : 'Online'}-Datenbank keine Partien.</p>
      {:else if rows.length}
        <table>
          <thead>
            <tr><th>Zug</th><th class="zahl">Partien</th><th class="balken-spalte">Weiß / Remis / Schwarz</th></tr>
          </thead>
          <tbody>
            {#each rows as r (r.uci)}
              <tr
                onclick={() => play(r.uci)}
                onmouseenter={() => (hover = r.uci)}
                onmouseleave={() => (hover = undefined)}
                title={`Ø Elo ${r.elo}`}
              >
                <td><button class="zugknopf" onclick={(e) => { e.stopPropagation(); play(r.uci); }}>{r.san}</button></td>
                <td class="zahl">{formatCount(r.games)}<small>{r.share >= 1 ? Math.round(r.share) : '<1'} %</small></td>
                <td class="balken-spalte">
                  <div class="balken" aria-label={`Weiß ${r.pct[0]} %, Remis ${r.pct[1]} %, Schwarz ${r.pct[2]} %`}>
                    <span class="w" style="width:{r.pct[0]}%">{r.pct[0] >= 12 ? r.pct[0] + ' %' : ''}</span><span class="d" style="width:{r.pct[1]}%">{r.pct[1] >= 12 ? r.pct[1] + ' %' : ''}</span><span class="b" style="width:{r.pct[2]}%">{r.pct[2] >= 12 ? r.pct[2] + ' %' : ''}</span>
                  </div>
                </td>
              </tr>
            {/each}
          </tbody>
          <tfoot>
            <tr>
              <td>Σ</td>
              <td class="zahl">{formatCount(result?.total ?? 0)}</td>
              <td class="balken-spalte">
                <div class="balken">
                  <span class="w" style="width:{totalPct[0]}%">{totalPct[0]} %</span><span class="d" style="width:{totalPct[1]}%">{totalPct[1] >= 12 ? totalPct[1] + ' %' : ''}</span><span class="b" style="width:{totalPct[2]}%">{totalPct[2]} %</span>
                </div>
              </td>
            </tr>
          </tfoot>
        </table>
      {:else}
        <p class="hinweis">Lade …</p>
      {/if}
    </div>

    <div class="navi" role="group" aria-label="Navigation">
      <button onclick={first} disabled={current === tree.root} title="Zum Anfang (Pfeil hoch)" aria-label="Zum Anfang">⏮</button>
      <button onclick={prev} disabled={!current.parent} title="Zurück (Pfeil links)" aria-label="Einen Halbzug zurück">◀</button>
      <button onclick={next} disabled={!current.children.length} title="Vor (Pfeil rechts)" aria-label="Einen Halbzug vor">▶</button>
      <button onclick={last} disabled={!current.children.length} title="Zum Ende (Pfeil runter)" aria-label="Zum Ende">⏭</button>
      <button onclick={flip} title="Brett drehen (Taste F)" aria-label="Brett drehen">⇅</button>
    </div>

    <label class="suche">
      <span>Eröffnung suchen</span>
      <input type="search" bind:value={query} placeholder="z. B. Sizilianisch Najdorf oder B90" autocomplete="off" />
    </label>
    {#if results.length}
      <ul class="treffer">
        {#each results as o}
          <li><button onclick={() => loadLine(o.san)} title={o.nameEn}><span class="eco">{o.eco}</span> {o.name}</button></li>
        {/each}
      </ul>
    {:else if query.trim().length >= 2 && openings}
      <p class="leise">Keine Eröffnung gefunden.</p>
    {/if}

    <div class="knoepfe">
      <button onclick={toAnalysis} disabled={current === tree.root && !current.children.length}>In der Analyse öffnen</button>
      <button class="breit" onclick={reset}>Zurück zur Ausgangsstellung</button>
    </div>
    <p class="quellenhinweis">
      Online-Partien: <a href="https://database.lichess.org/" target="_blank" rel="noopener">Lichess-Datenbank</a> (CC0).
      Meisterpartien: <a href="https://theweekinchess.com/" target="_blank" rel="noopener">The Week in Chess</a>.
      {#if result?.daten}Datenstand {result.daten}.{/if}
    </p>
  </aside>
</main>

{#if promotion}
  <PromotionDialog color={view.turn} onPick={onPromotion} />
{/if}

<style>
  .name {
    display: flex;
    gap: 0.5rem;
    align-items: baseline;
    min-height: 1.6rem;
    line-height: 1.3;
  }
  .eco {
    font: 600 0.8rem ui-monospace, monospace;
    background: var(--akzent-hell);
    border-radius: 4px;
    padding: 0.05rem 0.35rem;
    flex: none;
  }
  .leise,
  .hinweis {
    color: var(--leise);
    font-size: 0.9rem;
  }
  .hinweis {
    margin: 0.5rem;
  }
  .linie {
    display: flex;
    flex-wrap: wrap;
    gap: 0.1rem 0.15rem;
    align-items: baseline;
    border: 1px solid var(--rand);
    border-radius: 7px;
    background: var(--feld);
    padding: 0.35rem 0.45rem;
    max-height: 5.6rem;
    overflow-y: auto;
  }
  .nummer {
    color: var(--leise);
    margin-left: 0.2rem;
  }
  .zug {
    border: 0;
    padding: 0 0.2rem;
    background: none;
    color: var(--text);
    font-weight: 600;
    border-radius: 4px;
  }
  .zug.start {
    font-weight: 400;
    color: var(--leise);
  }
  .zug.danach {
    font-weight: 400;
    color: var(--leise);
  }
  .zug.aktuell {
    background: var(--akzent);
    color: #fff;
  }
  .quelle {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0;
  }
  .quelle button {
    border-radius: 0;
  }
  .quelle button:first-child {
    border-radius: 6px 0 0 6px;
  }
  .quelle button:last-child {
    border-radius: 0 6px 6px 0;
    border-left: 0;
  }
  .quelle button.aktiv {
    background: var(--akzent);
    border-color: var(--akzent);
    color: #fff;
    font-weight: 600;
  }
  .statistik {
    border: 1px solid var(--rand);
    border-radius: 7px;
    background: var(--feld);
    max-height: 420px;
    overflow-y: auto;
    transition: opacity 0.15s;
  }
  .statistik.laedt {
    opacity: 0.6;
  }
  table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.92rem;
  }
  th {
    text-align: left;
    font-weight: 600;
    font-size: 0.8rem;
    color: var(--leise);
    padding: 0.3rem 0.4rem;
    position: sticky;
    top: 0;
    white-space: nowrap;
    background: var(--feld);
  }
  td {
    padding: 0.22rem 0.4rem;
    white-space: nowrap;
  }
  tbody tr {
    cursor: pointer;
  }
  tbody tr:hover {
    background: var(--akzent-hell);
  }
  tfoot td {
    border-top: 1px solid var(--rand);
    font-weight: 600;
  }
  .zahl {
    text-align: right;
    font-variant-numeric: tabular-nums;
  }
  .zahl small {
    display: inline-block;
    width: 3.4em;
    margin-left: 0.3em;
    color: var(--leise);
    font-weight: 400;
  }
  .zugknopf {
    border: 0;
    background: none;
    padding: 0;
    font-weight: 700;
    color: var(--text);
  }
  .balken-spalte {
    width: 50%;
  }
  .balken {
    display: flex;
    height: 1.25rem;
    border-radius: 4px;
    overflow: hidden;
    border: 1px solid #888;
    font-size: 0.72rem;
    line-height: 1.2rem;
    min-width: 110px;
  }
  .balken span {
    text-align: center;
    overflow: hidden;
  }
  .balken .w {
    background: #fff;
    color: #222;
  }
  .balken .d {
    background: #a0a0a0;
    color: #111;
  }
  .balken .b {
    background: #333;
    color: #eee;
  }
  .navi {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 0.3rem;
  }
  .navi button {
    font-size: 1.1rem;
    padding: 0.45rem 0;
  }
  .suche {
    display: grid;
    gap: 0.25rem;
    font-weight: 600;
    font-size: 0.92rem;
  }
  .suche input {
    font: inherit;
    font-weight: 400;
    padding: 0.4rem 0.5rem;
    border: 1px solid var(--rand);
    border-radius: 6px;
    background: var(--feld);
    color: var(--text);
  }
  .treffer {
    list-style: none;
    margin: 0;
    padding: 0;
    max-height: 220px;
    overflow-y: auto;
    border: 1px solid var(--rand);
    border-radius: 7px;
  }
  .treffer button {
    display: block;
    width: 100%;
    text-align: left;
    border: 0;
    border-radius: 0;
    background: none;
    padding: 0.35rem 0.5rem;
    font-size: 0.9rem;
  }
  .treffer li + li button {
    border-top: 1px solid var(--rand);
  }
  .treffer button:hover {
    background: var(--akzent-hell);
  }
  .quellenhinweis {
    font-size: 0.78rem;
    color: var(--leise);
    margin: 0;
  }
  .quellenhinweis a {
    color: inherit;
  }
</style>
