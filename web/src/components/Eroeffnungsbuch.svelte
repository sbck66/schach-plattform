<script lang="ts">
  import { parseUci } from 'chessops/util';
  import { makeSan } from 'chessops/san';
  import type { NormalMove } from 'chessops/types';
  import { AnalysisTree, positionFromFen } from '../lib/tree';
  import { germanSan } from '../lib/game';
  import { fetchMoves, formatCount, games, percentages, type ExplorerResult, type Source } from '../lib/explorer';
  import { settings, persistSettings } from '../lib/store.svelte';

  /** Eingeblendetes Eröffnungsbuch (Zugstatistik) für eine Stellung, z. B. im Analysebrett. */
  interface Props {
    fen: string;
    active: boolean;
    /** Zug aus dem Buch übernehmen */
    onPlay: (uci: string) => void;
    /** Zug unter der Maus (für Pfeile auf dem Brett) */
    onHover?: (uci: string | undefined) => void;
  }
  let { fen, active, onPlay, onHover }: Props = $props();

  /** Ergebnis mit der Stellung, zu der es gehört: bleibt sichtbar, bis das nächste da ist (kein Springen). */
  let result = $state.raw<ExplorerResult | undefined>();
  let resultFen = $state('');
  let loading = $state(false);
  let error = $state('');

  let ctrl: AbortController | undefined;
  $effect(() => {
    const f = fen;
    const src = settings.explorerSource;
    if (!active) return;
    ctrl?.abort();
    ctrl = new AbortController();
    const mine = ctrl;
    loading = true;
    error = '';
    const timer = setTimeout(() => {
      fetchMoves(f, src, mine.signal)
        .then((r) => {
          if (mine === ctrl) {
            result = r;
            resultFen = f;
          }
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

  const rows = $derived.by(() => {
    const r = result;
    if (!r || !resultFen) return [];
    const pos = positionFromFen(resultFen);
    return r.moves.flatMap((m) => {
      const mv = parseUci(m.uci) as NormalMove | undefined;
      if (!mv) return [];
      const legal = AnalysisTree.normalize(pos, mv);
      if (!legal) return [];
      const n = games(m);
      return [{ ...m, san: germanSan(makeSan(pos, legal)), games: n, share: r.total ? (100 * n) / r.total : 0, pct: percentages(m) }];
    });
  });
  const totalPct = $derived(
    percentages(rows.reduce((a, m) => ({ white: a.white + m.white, draws: a.draws + m.draws, black: a.black + m.black }), { white: 0, draws: 0, black: 0 })),
  );

  function setSource(s: Source) {
    settings.explorerSource = s;
    persistSettings();
  }
</script>

<div class="buch">
  <div class="quelle" role="radiogroup" aria-label="Datenbasis">
    <button role="radio" aria-checked={settings.explorerSource === 'meister'} class:aktiv={settings.explorerSource === 'meister'} onclick={() => setSource('meister')}
      >Meister</button
    >
    <button role="radio" aria-checked={settings.explorerSource === 'online'} class:aktiv={settings.explorerSource === 'online'} onclick={() => setSource('online')}
      >Online</button
    >
  </div>
  <div class="statistik" class:laedt={loading} aria-busy={loading}>
    {#if error}
      <p class="hinweis">{error}</p>
    {:else if result && result.daten === null}
      <p class="hinweis">Die Partiedatenbank ist noch nicht eingespielt.</p>
    {:else if result && rows.length === 0}
      <p class="hinweis">Zu dieser Stellung gibt es in der {settings.explorerSource === 'meister' ? 'Meister' : 'Online'}-Datenbank keine Partien.</p>
    {:else if rows.length}
      <table>
        <thead>
          <tr><th>Zug</th><th class="zahl">Partien</th><th class="balken-spalte">Weiß / Remis / Schwarz</th></tr>
        </thead>
        <tbody>
          {#each rows as r (r.uci)}
            <tr onclick={() => onPlay(r.uci)} onmouseenter={() => onHover?.(r.uci)} onmouseleave={() => onHover?.(undefined)} title={`Ø Elo ${r.elo}`}>
              <td
                ><button
                  class="zugknopf"
                  onclick={(e) => {
                    e.stopPropagation();
                    onPlay(r.uci);
                  }}>{r.san}</button
                ></td
              >
              <td class="zahl"><small>{r.share >= 1 ? Math.round(r.share) : '<1'} %</small>{formatCount(r.games)}</td>
              <td class="balken-spalte">
                <div class="balken" aria-label={`Weiß ${r.pct[0]} %, Remis ${r.pct[1]} %, Schwarz ${r.pct[2]} %`}>
                  <span class="w" style="width:{r.pct[0]}%">{r.pct[0] >= 12 ? r.pct[0] + ' %' : ''}</span><span class="d" style="width:{r.pct[1]}%"
                    >{r.pct[1] >= 12 ? r.pct[1] + ' %' : ''}</span
                  ><span class="b" style="width:{r.pct[2]}%">{r.pct[2] >= 12 ? r.pct[2] + ' %' : ''}</span>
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
                <span class="w" style="width:{totalPct[0]}%">{totalPct[0] >= 12 ? totalPct[0] + ' %' : ''}</span><span class="d" style="width:{totalPct[1]}%"
                  >{totalPct[1] >= 12 ? totalPct[1] + ' %' : ''}</span
                ><span class="b" style="width:{totalPct[2]}%">{totalPct[2] >= 12 ? totalPct[2] + ' %' : ''}</span>
              </div>
            </td>
          </tr>
        </tfoot>
      </table>
    {:else}
      <p class="hinweis">Lade …</p>
    {/if}
  </div>
</div>

<style>
  .buch {
    display: grid;
    gap: 0.4rem;
  }
  .quelle {
    display: grid;
    grid-template-columns: 1fr 1fr;
  }
  .quelle button {
    border-radius: 0;
    padding: 0.25rem 0.5rem;
    font-size: 0.85rem;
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
    /* feste Höhe: Tabelle, Hinweis und Laden ändern die Seitenhöhe nicht */
    height: 236px;
    overflow-y: auto;
    overscroll-behavior: contain;
    transition: opacity 0.15s;
  }
  .statistik.laedt {
    opacity: 0.6;
  }
  .hinweis {
    margin: 0;
    padding: 0.6rem;
    color: var(--leise);
    font-size: 0.9rem;
  }
  table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.9rem;
  }
  th {
    text-align: left;
    font-weight: 600;
    font-size: 0.78rem;
    color: var(--leise);
    padding: 0.3rem 0.4rem;
    position: sticky;
    top: 0;
    white-space: nowrap;
    background: var(--feld);
  }
  td {
    padding: 0.2rem 0.4rem;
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
    width: 3em;
    margin-right: 0.3em;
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
    height: 1.2rem;
    border-radius: 4px;
    overflow: hidden;
    border: 1px solid #888;
    font-size: 0.7rem;
    line-height: 1.15rem;
    min-width: 100px;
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
</style>
