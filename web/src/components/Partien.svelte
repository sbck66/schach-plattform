<script lang="ts">
  import { AnalysisTree, normalizeGermanPgn, parsePgnGames, readPgnFile } from '../lib/tree';
  import { loadOpenings, type Openings } from '../lib/openings';
  import {
    exportUrl,
    laden,
    liste,
    loeschen,
    loeschenFilter,
    sammlungDaten,
    speichern,
    metaFromTree,
    suggestTitle,
    umbenennen,
    type Liste,
    type Partie,
    type PartieKopf,
  } from '../lib/partien';

  interface Props {
    active: boolean;
    /** Partie in der Analyse öffnen */
    onOpen: (p: Partie) => void;
    /** Laufende Computerpartie fortsetzen */
    onResume: (p: Partie) => void;
  }
  let { active, onOpen, onResume }: Props = $props();

  const ART_LABEL: Record<string, string> = { spiel: 'Gegen Computer', analyse: 'Analyse', import: 'Importiert', sammlung: 'Sammlung', mensch: 'Mensch gegen Mensch' };
  const ERGEBNIS_LABEL: Record<string, string> = { '1-0': '1–0', '0-1': '0–1', '1/2-1/2': '½–½', '*': '–' };

  let q = $state('');
  let art = $state('');
  let ergebnis = $state('');
  let nurLaufend = $state(false);
  let seite = $state(0);
  let data = $state.raw<Liste | undefined>();
  let loading = $state(false);
  let error = $state('');
  let info = $state('');
  let selected = $state<Set<number>>(new Set());
  let importBusy = $state('');

  let openings: Openings | undefined;
  loadOpenings()
    .then((o) => (openings = o))
    .catch(() => {});

  let reqNo = 0;
  async function refresh() {
    const my = ++reqNo;
    loading = true;
    error = '';
    try {
      const r = await liste({ q, art, ergebnis, laufend: nurLaufend, seite });
      if (my !== reqNo) return;
      data = r;
      const ids = new Set(r.partien.map((p) => p.id));
      selected = new Set([...selected].filter((id) => ids.has(id)));
    } catch (e) {
      if (my === reqNo) error = (e as Error).message;
    } finally {
      if (my === reqNo) loading = false;
    }
  }

  // Neu laden, wenn die Ansicht sichtbar wird oder sich ein Filter ändert (Suche verzögert)
  let timer: ReturnType<typeof setTimeout> | undefined;
  $effect(() => {
    const deps = [active, q, art, ergebnis, nurLaufend, seite];
    if (!deps[0]) return;
    clearTimeout(timer);
    timer = setTimeout(refresh, q ? 250 : 0);
    return () => clearTimeout(timer);
  });

  function filterChanged() {
    seite = 0;
  }

  const fmtDate = (s: string | null) => {
    if (!s) return '';
    const [d, t] = s.split(' ');
    const [y, m, day] = d.split('-');
    return `${day}.${m}.${y}${t ? ' ' + t.slice(0, 5) : ''}`;
  };

  async function open(p: PartieKopf) {
    try {
      onOpen(await laden(p.id));
    } catch (e) {
      error = (e as Error).message;
    }
  }

  async function resume(p: PartieKopf) {
    try {
      onResume(await laden(p.id));
    } catch (e) {
      error = (e as Error).message;
    }
  }

  async function rename(p: PartieKopf) {
    const t = prompt('Neuer Titel:', p.titel);
    if (t === null || !t.trim() || t === p.titel) return;
    try {
      await umbenennen(p.id, t);
      await refresh();
    } catch (e) {
      error = (e as Error).message;
    }
  }

  async function remove(ids: number[]) {
    if (!ids.length) return;
    const msg = ids.length === 1 ? 'Diese Partie endgültig löschen?' : `${ids.length} Partien endgültig löschen?`;
    if (!confirm(msg)) return;
    try {
      const r = await loeschen(ids);
      info = r.geloescht === 1 ? '1 Partie gelöscht.' : `${r.geloescht} Partien gelöscht.`;
      selected = new Set();
      await refresh();
    } catch (e) {
      error = (e as Error).message;
    }
  }

  function toggle(id: number) {
    const s = new Set(selected);
    if (s.has(id)) s.delete(id);
    else s.add(id);
    selected = s;
  }
  const allSelected = $derived(!!data?.partien.length && data.partien.every((p) => selected.has(p.id)));
  function toggleAll() {
    selected = allSelected ? new Set() : new Set(data?.partien.map((p) => p.id));
  }

  // ---------- PGN-Import ----------
  async function importFile(e: Event) {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    error = '';
    info = '';
    if (file.size > 50 * 1024 * 1024) {
      error = 'Die Datei ist größer als 50 MB.';
      return;
    }
    importBusy = 'Datei wird gelesen …';
    try {
      const text = normalizeGermanPgn(await readPgnFile(file));
      const raw = parsePgnGames(text);
      if (!raw.length) throw new Error('In der Datei wurde keine Partie gefunden.');
      if (raw.length === 1) {
        // Einzelne Partie: normaler Eintrag mit Spielern und Eröffnung
        const loaded = AnalysisTree.fromPgnGame(raw[0]);
        const title = suggestTitle(loaded.headers, 'analyse');
        const ev = loaded.headers.get('Event');
        await speichern({
          art: 'import',
          titel: ev && ev !== '?' && !/^\?+$/.test(ev) ? `${title} (${ev})` : title,
          pgn: loaded.tree.toPgn(loaded.headers),
          ...metaFromTree(loaded.tree, loaded.headers, openings),
        });
        info = `1 Partie aus „${file.name}“ importiert.`;
        art = '';
      } else {
        // Ganze Datei (z. B. Turnier): ein Eintrag, in der Analyse mit Partieauswahl
        importBusy = `${raw.length} Partien werden als Sammlung gespeichert …`;
        const d = sammlungDaten(text, raw.map((g) => g.headers), file.name);
        await speichern(d);
        info = `„${d.titel}“ mit ${raw.length} Partien als Sammlung gespeichert.`;
        art = '';
      }
      q = '';
      seite = 0;
      await refresh();
    } catch (e) {
      error = 'Import abgebrochen: ' + (e as Error).message;
      await refresh();
    } finally {
      importBusy = '';
    }
  }

  const filtered = $derived(!!(q || art || ergebnis || nurLaufend));
  async function removeAll() {
    if (!data?.gesamt) return;
    const msg = filtered
      ? `Alle ${data.gesamt} Partien, die zum Filter passen, endgültig löschen?`
      : `Wirklich ALLE ${data.gesamt} gespeicherten Partien endgültig löschen?`;
    if (!confirm(msg)) return;
    try {
      const r = await loeschenFilter({ q, art, ergebnis, laufend: nurLaufend });
      info = `${r.geloescht} ${r.geloescht === 1 ? 'Partie' : 'Partien'} gelöscht.`;
      selected = new Set();
      seite = 0;
      await refresh();
    } catch (e) {
      error = (e as Error).message;
    }
  }

  const seiten = $derived(data ? Math.max(1, Math.ceil(data.gesamt / data.proSeite)) : 1);
</script>

<main class="partien">
  <div class="kopf">
    <h1>Meine Partien</h1>
    <div class="aktionen">
      <label class="knopf datei" class:busy={!!importBusy}>
        <input type="file" accept=".pgn,.txt,application/x-chess-pgn,text/plain" onchange={importFile} disabled={!!importBusy} />
        PGN importieren …
      </label>
      <a class="knopf" href={exportUrl()} download>Alle als PGN</a>
    </div>
  </div>

  <div class="filter">
    <input type="search" placeholder="Suchen: Titel, Spieler, Eröffnung …" bind:value={q} oninput={filterChanged} aria-label="Suchen" />
    <select bind:value={art} onchange={filterChanged} aria-label="Art">
      <option value="">Alle Arten</option>
      <option value="spiel">Gegen Computer</option>
      <option value="mensch">Mensch gegen Mensch</option>
      <option value="analyse">Analysen</option>
      <option value="sammlung">Sammlungen</option>
      <option value="import">Importiert</option>
    </select>
    <select bind:value={ergebnis} onchange={filterChanged} aria-label="Ergebnis">
      <option value="">Alle Ergebnisse</option>
      <option value="1-0">1–0</option>
      <option value="0-1">0–1</option>
      <option value="1/2-1/2">½–½</option>
      <option value="*">offen</option>
    </select>
    <label class="haken"><input type="checkbox" bind:checked={nurLaufend} onchange={filterChanged} /> nur laufende</label>
  </div>

  {#if importBusy}<p class="hinweis" role="status">{importBusy}</p>{/if}
  {#if info}<p class="ok" role="status">{info}</p>{/if}
  {#if error}<p class="warnung" role="alert">{error}</p>{/if}

  {#if data && data.partien.length}
    <div class="auswahl">
      <span>{data.gesamt} {data.gesamt === 1 ? 'Partie' : 'Partien'}{selected.size ? ` · ${selected.size} ausgewählt` : ''}</span>
      {#if selected.size}
        <a class="knopf" href={exportUrl([...selected])} download>Auswahl als PGN</a>
        <button onclick={() => remove([...selected])}>Auswahl löschen</button>
      {/if}
      {#if data.gesamt > 1}
        <button class="rechts" onclick={removeAll}>{filtered ? `Alle ${data.gesamt} Treffer löschen` : 'Alle löschen'}</button>
      {/if}
    </div>
    <div class="tabelle">
      <table>
        <thead>
          <tr>
            <th class="wahl"><input type="checkbox" checked={allSelected} onchange={toggleAll} aria-label="Alle auswählen" /></th>
            <th>Titel</th>
            <th class="breit-nur">Weiß – Schwarz</th>
            <th>Ergebnis</th>
            <th class="breit-nur">Eröffnung</th>
            <th class="zahl">Züge</th>
            <th class="breit-nur">Geändert</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          {#each data.partien as p (p.id)}
            <tr class:gewaehlt={selected.has(p.id)}>
              <td class="wahl"><input type="checkbox" checked={selected.has(p.id)} onchange={() => toggle(p.id)} aria-label="Auswählen" /></td>
              <td>
                <button class="titel" onclick={() => open(p)} title="In der Analyse öffnen">{p.titel || '(ohne Titel)'}</button>
                <div class="art">
                  {(ART_LABEL[p.art] ?? p.art) + (p.art === 'sammlung' ? ` · ${p.zuege} Partien` : '')}{#if p.laufend}<span class="laeuft">{' · läuft'}</span>{/if}
                </div>
              </td>
              <td class="breit-nur">{#if p.art !== 'sammlung'}{p.weiss || '?'} – {p.schwarz || '?'}{/if}</td>
              <td>{p.art === 'sammlung' ? '' : (ERGEBNIS_LABEL[p.ergebnis] ?? p.ergebnis)}</td>
              <td class="breit-nur">{#if p.eco}<span class="eco">{p.eco}</span> {/if}{p.eroeffnung}</td>
              <td class="zahl">{p.art === 'sammlung' ? '' : p.zuege}</td>
              <td class="breit-nur datum">{fmtDate(p.geaendert)}</td>
              <td class="knoepfe-zeile">
                {#if p.laufend}<button class="haupt" onclick={() => resume(p)}>Fortsetzen</button>{/if}
                <button onclick={() => open(p)}>Analyse</button>
                <button onclick={() => rename(p)} title="Umbenennen" aria-label="Umbenennen">✎</button>
                <button onclick={() => remove([p.id])} title="Löschen" aria-label="Löschen">🗑</button>
              </td>
            </tr>
          {/each}
        </tbody>
      </table>
    </div>
    {#if seiten > 1}
      <div class="seiten">
        <button onclick={() => (seite = Math.max(0, seite - 1))} disabled={seite === 0}>◀ Zurück</button>
        <span>Seite {seite + 1} von {seiten}</span>
        <button onclick={() => (seite = Math.min(seiten - 1, seite + 1))} disabled={seite >= seiten - 1}>Weiter ▶</button>
      </div>
    {/if}
  {:else if data && !loading}
    <p class="leer">
      {q || art || ergebnis || nurLaufend
        ? 'Keine Partie passt zu diesem Filter.'
        : 'Noch keine Partien gespeichert. Partien gegen den Computer werden automatisch gespeichert; Analysebretter speicherst du in der Analyse mit „Speichern“.'}
    </p>
  {:else if loading}
    <p class="leer">Lade …</p>
  {/if}
</main>

<style>
  main.partien {
    display: block;
    max-width: 1100px;
    width: 100%;
    margin: 0 auto;
    padding: 1.25rem;
  }
  .kopf {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
  }
  h1 {
    font-size: 1.4rem;
    margin: 0;
  }
  .aktionen,
  .filter,
  .auswahl,
  .seiten {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    align-items: center;
  }
  .filter {
    margin: 1rem 0 0.75rem;
  }
  .filter input[type='search'] {
    flex: 1 1 16rem;
  }
  .filter input[type='search'],
  .filter select {
    font: inherit;
    padding: 0.5rem 0.6rem;
    border: 1px solid var(--rand);
    border-radius: 7px;
    background: var(--feld);
    color: var(--text);
  }
  .haken {
    display: flex;
    gap: 0.35rem;
    align-items: center;
  }
  .datei {
    cursor: pointer;
  }
  .datei input {
    display: none;
  }
  .datei.busy {
    opacity: 0.5;
    pointer-events: none;
  }
  .auswahl {
    margin-bottom: 0.5rem;
    color: var(--leise);
    font-size: 0.92rem;
  }
  .auswahl .rechts {
    margin-left: auto;
  }
  .auswahl button,
  .auswahl .knopf {
    font-size: 0.85rem;
    padding: 0.3rem 0.6rem;
  }
  .tabelle {
    background: var(--karte);
    border: 1px solid var(--rand);
    border-radius: 10px;
    overflow-x: auto;
  }
  table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.92rem;
  }
  th,
  td {
    text-align: left;
    padding: 0.5rem 0.6rem;
    border-bottom: 1px solid var(--rand);
    vertical-align: middle;
  }
  th {
    font-weight: 600;
    color: var(--leise);
    font-size: 0.82rem;
  }
  tbody tr:last-child td {
    border-bottom: 0;
  }
  tr.gewaehlt td {
    background: var(--akzent-hell);
  }
  .wahl {
    width: 2rem;
  }
  .zahl {
    text-align: right;
  }
  .datum {
    white-space: nowrap;
    color: var(--leise);
  }
  button.titel {
    border: 0;
    background: none;
    padding: 0;
    font-weight: 600;
    color: var(--text);
    text-align: left;
  }
  button.titel:hover {
    color: var(--akzent);
    text-decoration: underline;
  }
  .art {
    font-size: 0.8rem;
    color: var(--leise);
  }
  .laeuft {
    color: var(--akzent);
    font-weight: 600;
  }
  .eco {
    font: 600 0.78rem ui-monospace, monospace;
    background: var(--akzent-hell);
    border-radius: 4px;
    padding: 0.05rem 0.3rem;
  }
  .knoepfe-zeile {
    white-space: nowrap;
    text-align: right;
  }
  .knoepfe-zeile button {
    font-size: 0.82rem;
    padding: 0.3rem 0.55rem;
  }
  .seiten {
    justify-content: center;
    margin-top: 0.75rem;
  }
  .leer,
  .hinweis {
    color: var(--leise);
  }
  .ok {
    color: var(--akzent);
  }
  .warnung {
    color: #c0392b;
  }
  @media (max-width: 760px) {
    main.partien {
      padding: 0.75rem 0.5rem;
    }
    .breit-nur {
      display: none;
    }
  }
</style>
