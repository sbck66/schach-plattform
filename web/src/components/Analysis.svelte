<script lang="ts">
  import { onDestroy, onMount, tick } from 'svelte';
  import { chessgroundDests } from 'chessops/compat';
  import { parseSquare, parseUci } from 'chessops/util';
  import { makeSan } from 'chessops/san';
  import type { Role, NormalMove } from 'chessops/types';
  import type { Key } from 'chessground/types';
  import type { DrawShape } from 'chessground/draw';

  import Board from './Board.svelte';
  import CapturedPieces from './CapturedPieces.svelte';
  import EvalBar from './EvalBar.svelte';
  import PromotionDialog from './PromotionDialog.svelte';
  import { scrollWithin } from '../lib/scroll';
  import StellungsEditor from './StellungsEditor.svelte';
  import Eroeffnungsbuch from './Eroeffnungsbuch.svelte';
  import { AnalysisTree, NAG_SYMBOLS, gameTitle, normalizeGermanPgn, notationTokens, parsePgnGames, readPgnFile, positionFromFen, validateFen, type RawPgnGame, type TreeNode } from '../lib/tree';
  import { germanSan } from '../lib/game';
  import { Engine } from '../lib/engine';
  import { Analyzer, formatEval, MAX_DEPTH, type Evaluation } from '../lib/analyzer';
  import { sounds } from '../lib/sound';
  import { settings, persistSettings, type Handoff } from '../lib/store.svelte';
  import { loadOpenings, type Openings } from '../lib/openings';
  import { laden, metaFromTree, sammlungDaten, speichern as speichereServer, suggestTitle, type Art } from '../lib/partien';

  interface Props {
    active: boolean;
    /** Eine gespielte Partie, die analysiert werden soll (wird einmal übernommen) */
    incoming?: Handoff;
    onIncomingTaken: () => void;
    /** Ab der aktuellen Stellung gegen den Computer weiterspielen */
    onPlayFrom: (startFen: string, moves: string[]) => void;
  }
  let { active, incoming, onIncomingTaken, onPlayFrom }: Props = $props();

  const ENGINE_URL = new URL('engine/stockfish-19-lite-single.js', document.baseURI).href;
  const STORE_KEY = 'schach.analyse.v1';
  const promoChar: Record<string, string> = { queen: 'q', rook: 'r', bishop: 'b', knight: 'n' };

  let tree = $state.raw(new AnalysisTree());
  let headers = $state.raw(new Map<string, string>());
  let currentId = $state(0);
  let rev = $state(0);
  let orientation = $state<'white' | 'black'>('white');
  let promotion = $state<{ from: Key; to: Key } | undefined>();
  let evaluation = $state<Evaluation | undefined>();
  let engineError = $state('');

  // Import
  let showImport = $state(false);
  let showEditor = $state(false);
  let pgnText = $state('');
  let fenText = $state('');
  let importError = $state('');
  let warnings = $state<string[]>([]);
  let games = $state.raw<RawPgnGame[]>([]);
  let gameIndex = $state(0);
  let copied = $state('');

  // Auf dem Server gespeichertes Analysebrett („Meine Partien“)
  const DOC_KEY = 'schach.analyse.dok.v1';
  interface Doc {
    id: number;
    titel: string;
    art: Art;
    /** PGN beim letzten Speichern (für die Anzeige „ungespeichert“) */
    savedPgn: string;
    /** Bei einer Sammlung: gewählte Partie */
    index?: number;
  }
  /** Zuletzt geladene PGN-Datei mit mehreren Partien (zum Speichern als Sammlung) */
  let source = $state.raw<{ text: string; name: string } | undefined>();
  let doc = $state<Doc | undefined>();
  let changes = $state(0);
  let saveDialog = $state<{ asNew: boolean; titel: string } | undefined>();
  let saveBusy = $state(false);
  let saveError = $state('');
  const dirty = $derived.by(() => {
    changes;
    rev;
    if (!doc) return tree.root.children.length > 0;
    return tree.toPgn(headers) !== doc.savedPgn;
  });

  let openings = $state.raw<Openings | undefined>();
  onMount(() => {
    loadOpenings()
      .then((o) => (openings = o))
      .catch(() => {});
  });
  /** Eröffnungsname zur aktuellen Stellung (letzte benannte Stellung auf dem Weg dorthin). */
  const opening = $derived.by(() => {
    rev;
    if (!openings || tree.root.fen.split(' ')[0] !== 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR') return undefined;
    return openings.forLine([tree.root, ...tree.path(current)].map((n) => n.fen));
  });

  let engine: Engine | undefined;
  const analyzer = new Analyzer(() => (engine ??= new Engine(ENGINE_URL, (m) => (engineError = m))));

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
      tokens: notationTokens(tree, germanSan),
      end: pos.isEnd(),
      mate: pos.isCheckmate(),
      stalemate: pos.isStalemate(),
    };
  });

  /** Hauptvariante der Engine in deutscher Notation mit Zugnummern. */
  const pvLine = $derived.by(() => {
    const e = evaluation;
    if (!e || e.fen !== current.fen || !e.pv.length) return [];
    const pos = positionFromFen(e.fen);
    const out: { text: string; uci: string }[] = [];
    let ply = current.ply;
    for (const u of e.pv.slice(0, 12)) {
      const m = parseUci(u) as NormalMove | undefined;
      if (!m || !pos.isLegal(m)) break;
      ply++;
      const white = ply % 2 === 1;
      const no = Math.ceil(ply / 2);
      const prefix = white ? `${no}. ` : out.length === 0 ? `${no}… ` : '';
      out.push({ text: prefix + germanSan(makeSan(pos, m)), uci: u });
      pos.play(m);
    }
    return out;
  });

  /** Zug im Eröffnungsbuch unter der Maus */
  let bookHover = $state<string | undefined>();
  $effect(() => {
    current;
    bookHover = undefined;
  });
  const bookShown = $derived(settings.bookOpen && !settings.hideNotation);
  function toggleBook() {
    settings.bookOpen = !settings.bookOpen;
    persistSettings();
  }

  const shapes = $derived.by((): DrawShape[] => {
    // Ausgeblendete Ansicht: keine Pfeile (chessground würde mit Brettgröße 0 rechnen)
    if (!active || hidden) return [];
    if (bookShown && bookHover) return [{ orig: bookHover.slice(0, 2) as Key, dest: bookHover.slice(2, 4) as Key, brush: 'blue' }];
    const e = evaluation;
    if (!settings.engineOn || !e || e.fen !== current.fen || !e.pv[0]) return [];
    return [{ orig: e.pv[0].slice(0, 2) as Key, dest: e.pv[0].slice(2, 4) as Key, brush: 'paleBlue' }];
  });

  // ---------- Engine ----------
  $effect(() => {
    const fen = current.fen;
    if (!active || !settings.engineOn || hidden || view.end) {
      analyzer.stop();
      engine?.stop();
      if (view.end) evaluation = undefined;
      return;
    }
    evaluation = analyzer.cached(fen);
    void analyzer.analyze(fen, (e) => {
      if (e.fen === current.fen) evaluation = e;
    });
  });

  function toggleEngine() {
    settings.engineOn = !settings.engineOn;
    persistSettings();
  }

  // ---------- Navigation ----------
  function goto(n: TreeNode | undefined) {
    if (!n) return;
    feedback = undefined;
    currentId = n.id;
  }
  const prev = () => goto(current.parent);
  const next = () => goto(current.children[0]);
  const first = () => goto(tree.root);
  const last = () => goto(tree.lineEnd(current));

  function onKey(e: KeyboardEvent) {
    if (!active || promotion || showImport || saveDialog || showEditor) return;
    if ((e.ctrlKey || e.metaKey) && e.key === 's') {
      e.preventDefault();
      saveClick(false);
      return;
    }
    const tag = (e.target as HTMLElement)?.tagName;
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
    const map: Record<string, () => void> = { ArrowLeft: prev, ArrowRight: next, ArrowUp: first, Home: first, ArrowDown: last, End: last, f: flip };
    const fn = map[e.key];
    if (fn) {
      e.preventDefault();
      fn();
    }
  }

  function flip() {
    orientation = orientation === 'white' ? 'black' : 'white';
  }

  // ---------- Züge auf dem Brett ----------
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

  // ---------- Aufgabenmodus (Notation ausgeblendet) ----------
  const hidden = $derived(settings.hideNotation);
  let feedback = $state<{ ok: boolean; text: string } | undefined>();
  let replyTimer: ReturnType<typeof setTimeout> | undefined;

  function toggleHidden() {
    settings.hideNotation = !settings.hideNotation;
    persistSettings();
    feedback = undefined;
    if (settings.hideNotation) goto(tree.root);
  }

  /** Zug im Aufgabenmodus: mit der Hauptvariante (der Lösung) vergleichen. */
  function playPuzzle(uci: string): boolean {
    const solution = current.children[0];
    if (!solution) return false; // keine Lösung mehr vorhanden: frei weiterspielen
    const before = current.children.length;
    const n = tree.addMove(current, uci);
    if (!n) {
      rev++;
      return true;
    }
    clearTimeout(replyTimer);
    if (n === solution) {
      if (n.check) sounds.check();
      else sounds.move();
      currentId = n.id;
      rev++;
      const reply = n.children[0];
      if (!reply) {
        feedback = { ok: true, text: '✓ Richtig – Aufgabe gelöst!' };
        sounds.end();
        return true;
      }
      feedback = { ok: true, text: '✓ Richtig' };
      replyTimer = setTimeout(() => {
        if (currentId !== n.id) return;
        currentId = reply.id;
        sounds.move();
        rev++;
        if (!reply.children[0]) feedback = { ok: true, text: '✓ Richtig – Aufgabe gelöst!' };
      }, 500);
      return true;
    }
    // Falscher Zug: kurz zeigen, dann zurücknehmen (der Baum bleibt unverändert)
    const back = current;
    const neu = current.children.length !== before;
    currentId = n.id;
    rev++;
    feedback = { ok: false, text: '✗ Das ist nicht die Lösung. Versuch es noch einmal.' };
    replyTimer = setTimeout(() => {
      if (neu) tree.remove(n);
      currentId = back.id;
      rev++;
    }, 700);
    return true;
  }

  function play(uci: string) {
    if (hidden && playPuzzle(uci)) return;
    const before = current.children.length;
    const n = tree.addMove(current, uci);
    if (!n) {
      rev++;
      return;
    }
    if (n.check) sounds.check();
    else sounds.move();
    if (current.children.length !== before) save();
    currentId = n.id;
    rev++;
  }

  function playPv(i: number) {
    let n: TreeNode | undefined = current;
    for (const step of pvLine.slice(0, i + 1)) {
      n = n && tree.addMove(n, step.uci);
    }
    if (n) {
      currentId = n.id;
      save();
      rev++;
    }
  }

  function removeCurrent() {
    const p = tree.remove(current);
    if (p) {
      currentId = p.id;
      save();
      rev++;
    }
  }

  // ---------- Bemerkungen und Zeichen ----------
  const MOVE_NAGS = [1, 2, 3, 4, 5, 6];
  const NAG_TITLES: Record<number, string> = {
    1: 'Guter Zug',
    2: 'Fehler',
    3: 'Sehr guter Zug',
    4: 'Grober Fehler',
    5: 'Interessanter Zug',
    6: 'Zweifelhafter Zug',
  };

  /** Bemerkung und Zeichen des gewählten Zugs (rev, weil der Knoten dasselbe Objekt bleibt) */
  const bem = $derived.by(() => {
    rev;
    return { text: current.comments.join(' '), nags: [...current.nags] };
  });

  function toggleNag(n: number) {
    const had = current.nags.includes(n);
    // Nur ein Zugzeichen (!, ? …) pro Zug; Stellungsbewertungen bleiben erhalten.
    current.nags = current.nags.filter((x) => !MOVE_NAGS.includes(x));
    if (!had) current.nags.unshift(n);
    rev++;
    save();
  }

  function setComment(text: string) {
    // „}“ würde den PGN-Kommentar beenden
    const t = text.replace(/[{}]/g, (c) => (c === '{' ? '(' : ')'));
    current.comments = t.trim() ? [t] : [];
    rev++;
    save();
  }

  function promoteCurrent() {
    tree.promote(current);
    save();
    rev++;
  }

  // ---------- Laden ----------
  function setTree(t: AnalysisTree, h: Map<string, string>, goEnd = false, newDoc?: Doc) {
    analyzer.stop();
    tree = t;
    headers = h;
    doc = newDoc;
    persistDoc();
    currentId = goEnd && !settings.hideNotation ? tree.lineEnd(tree.root).id : 0;
    feedback = undefined;
    evaluation = undefined;
    rev++;
    save();
  }

  function loadPgn(text: string, name = '', sammlung?: Doc) {
    importError = '';
    warnings = [];
    let parsed: RawPgnGame[];
    try {
      parsed = parsePgnGames(text);
    } catch (e) {
      importError = 'Die PGN konnte nicht gelesen werden: ' + String(e);
      return;
    }
    if (!parsed.length || (parsed.length === 1 && !parsed[0].moves.children.length && !parsed[0].headers.has('FEN'))) {
      importError = 'In diesem Text wurde keine Partie gefunden. Erwartet wird PGN, z. B. „1. e4 e5 2. Sf3 …“.';
      return;
    }
    if (parsed.length > 5000) {
      warnings = [`Die Datei enthält ${parsed.length} Partien; angezeigt werden die ersten 5000.`];
      parsed = parsed.slice(0, 5000);
    }
    games = parsed;
    source = parsed.length > 1 && !sammlung ? { text, name } : undefined;
    doc = sammlung;
    selectGame(Math.min(sammlung?.index ?? 0, parsed.length - 1));
    showImport = false;
  }

  function selectGame(i: number) {
    gameIndex = i;
    const loaded = AnalysisTree.fromPgnGame(games[i]);
    const w = warnings.filter((x) => x.startsWith('Die Datei enthält'));
    // Innerhalb einer gespeicherten Sammlung bleibt sie das geöffnete Dokument
    const keep = doc?.art === 'sammlung' ? { ...doc, index: i, savedPgn: loaded.tree.toPgn(loaded.headers) } : undefined;
    setTree(loaded.tree, loaded.headers, false, keep);
    warnings = [...w, ...loaded.warnings];
  }

  /** Ganze geladene Datei (z. B. Turnier) als einen Eintrag in „Meine Partien“ speichern. */
  async function saveCollection() {
    if (!source || games.length < 2) return;
    saveBusy = true;
    try {
      const r = await speichereServer(sammlungDaten(source.text, games.map((g) => g.headers), source.name));
      doc = { id: r.id, titel: r.partie.titel, art: 'sammlung', index: gameIndex, savedPgn: tree.toPgn(headers) };
      persistDoc();
      source = undefined;
      copied = `Sammlung „${r.partie.titel}“ mit ${games.length} Partien gespeichert.`;
      setTimeout(() => (copied = ''), 3500);
    } catch (e) {
      copied = 'Speichern fehlgeschlagen: ' + (e as Error).message;
    } finally {
      saveBusy = false;
    }
  }

  function importText() {
    loadPgn(normalizeGermanPgn(pgnText));
  }

  async function importFile(e: Event) {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (!file) return;
    if (file.size > 30 * 1024 * 1024) {
      importError = 'Die Datei ist größer als 30 MB. Bitte eine kleinere Datei wählen.';
      return;
    }
    const text = await readPgnFile(file);
    pgnText = text.length < 200000 ? text : '';
    loadPgn(normalizeGermanPgn(text), file.name);
    (e.target as HTMLInputElement).value = '';
  }

  function importFen() {
    importError = '';
    const err = validateFen(fenText);
    if (err) {
      importError = err;
      return;
    }
    games = [];
    warnings = [];
    setTree(new AnalysisTree(fenText.trim()), new Map());
    showImport = false;
  }

  /** Selbst aufgebaute Stellung als neues Analysebrett */
  function editorFertig(fen: string) {
    showEditor = false;
    games = [];
    warnings = [];
    setTree(new AnalysisTree(fen), new Map());
  }

  function newBoard() {
    games = [];
    warnings = [];
    setTree(new AnalysisTree(), new Map());
  }

  // ---------- Export und Speichern ----------
  let saveTimer: ReturnType<typeof setTimeout> | undefined;
  function save() {
    changes++;
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => {
      try {
        localStorage.setItem(STORE_KEY, tree.toPgn(headers));
      } catch {
        /* ohne Speichern weiter */
      }
    }, 300);
  }

  function persistDoc() {
    try {
      if (doc) localStorage.setItem(DOC_KEY, JSON.stringify(doc));
      else localStorage.removeItem(DOC_KEY);
    } catch {
      /* ohne */
    }
  }

  /** Speichern: überschreibt ein gespeichertes Analysebrett, sonst Titel abfragen. */
  function saveClick(asNew: boolean) {
    saveError = '';
    if (!asNew && doc && doc.art === 'analyse') {
      void saveToServer(doc.titel, false);
      return;
    }
    const base = !doc || doc.art === 'sammlung' ? suggestTitle(headers, 'analyse') : doc.art === 'analyse' ? doc.titel + ' (Kopie)' : 'Analyse: ' + doc.titel;
    saveDialog = { asNew, titel: base };
  }

  async function saveToServer(titel: string, asNew: boolean) {
    saveBusy = true;
    saveError = '';
    try {
      const pgn = tree.toPgn(headers);
      const r = await speichereServer({
        id: !asNew && doc?.art === 'analyse' ? doc.id : undefined,
        art: 'analyse',
        titel: titel.trim() || suggestTitle(headers, 'analyse'),
        pgn,
        ...metaFromTree(tree, headers, openings),
      });
      doc = { id: r.id, titel: r.partie.titel, art: 'analyse', savedPgn: pgn };
      persistDoc();
      saveDialog = undefined;
      copied = 'Gespeichert in „Meine Partien“.';
      setTimeout(() => (copied = ''), 2500);
    } catch (e) {
      saveError = (e as Error).message;
      if (!saveDialog) copied = 'Speichern fehlgeschlagen: ' + saveError;
    } finally {
      saveBusy = false;
    }
  }

  async function copyPgn() {
    const pgn = tree.toPgn(headers);
    try {
      await navigator.clipboard.writeText(pgn);
      copied = 'PGN kopiert.';
    } catch {
      pgnText = pgn;
      showImport = true;
      copied = '';
    }
    setTimeout(() => (copied = ''), 2500);
  }

  function downloadPgn() {
    const blob = new Blob([tree.toPgn(headers)], { type: 'application/x-chess-pgn' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    const w = headers.get('White') ?? 'partie';
    const b = headers.get('Black') ?? '';
    a.download = `${w}${b ? '-' + b : ''}`.replace(/[^\p{L}\p{N}_-]+/gu, '_').slice(0, 60) + '.pgn';
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  }

  onMount(() => {
    try {
      const saved = localStorage.getItem(STORE_KEY);
      if (saved) {
        const [g] = AnalysisTree.fromPgn(saved);
        if (g) {
          tree = g.tree;
          headers = g.headers;
          rev++;
        }
        const d = localStorage.getItem(DOC_KEY);
        if (d) doc = JSON.parse(d) as Doc;
        // Bei einer Sammlung die Partieauswahl vom Server wiederherstellen
        if (doc?.art === 'sammlung') {
          const want = doc;
          laden(want.id)
            .then((p) => {
              if (doc !== want) return;
              games = parsePgnGames(p.pgn).slice(0, 5000);
              gameIndex = Math.min(want.index ?? 0, games.length - 1);
            })
            .catch(() => {});
        }
      }
    } catch {
      /* gespeicherte Analyse unlesbar – leeres Brett */
    }
  });

  $effect(() => {
    if (incoming?.doc?.art === 'sammlung' && incoming.pgn) {
      warnings = [];
      loadPgn(incoming.pgn, '', { ...incoming.doc, savedPgn: '', index: 0 });
      onIncomingTaken();
    } else if (incoming) {
      games = [];
      warnings = [];
      const loaded = incoming.pgn ? AnalysisTree.fromPgn(incoming.pgn)[0] : undefined;
      if (loaded) {
        warnings = loaded.warnings;
        const d = incoming.doc;
        setTree(loaded.tree, loaded.headers, true, d ? { ...d, savedPgn: loaded.tree.toPgn(loaded.headers) } : undefined);
      } else {
        setTree(AnalysisTree.fromMoves(incoming.startFen, incoming.moves), incoming.headers, true);
      }
      onIncomingTaken();
    }
  });

  onDestroy(() => {
    analyzer.stop();
    engine?.terminate();
  });

  // aktuellen Zug in der Notation sichtbar halten
  let notationEl: HTMLDivElement | undefined = $state();
  $effect(() => {
    currentId;
    void tick().then(() => {
      // nur die Notation scrollen, nie die Seite (sonst springt das Brett auf dem Handy aus dem Bild)
      scrollWithin(notationEl, notationEl?.querySelector('.zug.aktuell') as HTMLElement | null);
    });
  });

  const headerLine = $derived.by(() => {
    const clean = (v?: string) => (v && !/^\?+$/.test(v) && !v.startsWith('????') ? v : undefined);
    const w = clean(headers.get('White'));
    const b = clean(headers.get('Black'));
    const ev = [clean(headers.get('Event')), clean(headers.get('Site')), clean(headers.get('Date'))].filter(Boolean).join(' · ');
    const res = clean(headers.get('Result'));
    return { players: w || b ? `${w ?? '?'} – ${b ?? '?'}` : '', ev, res: res && res !== '*' ? res : '' };
  });
</script>

<svelte:window onkeydown={onKey} />

{#snippet navi(wo: string)}
  <div class="navi {wo}" role="group" aria-label="Zugsteuerung">
    <button onclick={first} disabled={current === tree.root} title="Zum Anfang (Pfeil hoch)" aria-label="Zum Anfang">⏮</button>
    <button onclick={prev} disabled={!current.parent} title="Zurück (Pfeil links)" aria-label="Einen Halbzug zurück">◀</button>
    <button onclick={next} disabled={!current.children.length} title="Vor (Pfeil rechts)" aria-label="Einen Halbzug vor">▶</button>
    <button onclick={last} disabled={!current.children.length} title="Zum Ende (Pfeil runter)" aria-label="Zum Ende">⏭</button>
    <button onclick={flip} title="Brett drehen (Taste F)" aria-label="Brett drehen">⇅</button>
  </div>
{/snippet}


<main class="analyse">
  <section class="brett" aria-label="Analysebrett">
    <div class="mit-leiste">
    {#if settings.engineOn && !hidden}
      <EvalBar evaluation={evaluation?.fen === current.fen ? evaluation : undefined} {orientation} />
    {/if}
    <div class="brett-innen">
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
    </div>
    </div>
    <!-- Handy/Tablet: Zugsteuerung direkt unter dem Brett -->
    {@render navi('navi-brett')}
  </section>

  <aside class="panel">
    <div class="dokument">
      <span class="dok-titel" title={doc ? 'Gespeichert in „Meine Partien“' : 'Noch nicht gespeichert'}>
        {doc ? doc.titel : 'Neues Analysebrett'}{#if doc?.art === 'sammlung'}<span class="leise">{' · Sammlung'}</span>{/if}{#if dirty}<span class="ungespeichert" title="Ungespeicherte Änderungen"> •</span>{/if}
      </span>
      <span class="dok-knoepfe">
        <button onclick={() => saveClick(false)} disabled={saveBusy} title="In „Meine Partien“ speichern">Speichern</button>
        <button onclick={() => saveClick(true)} disabled={saveBusy}>Speichern unter …</button>
        <a class="knopf" href="#/partien">Öffnen …</a>
      </span>
    </div>

    {#if headerLine.players || headerLine.ev}
      <div class="kopfdaten">
        {#if headerLine.players}<strong>{headerLine.players}</strong> {headerLine.res}{/if}
        {#if headerLine.ev}<div class="leise">{headerLine.ev}</div>{/if}
      </div>
    {/if}

    {#if !hidden}
      <button
        class="eroeffnung"
        class:offen={bookShown}
        aria-expanded={bookShown}
        title={bookShown ? 'Eröffnungsbuch ausblenden' : 'Eröffnungsbuch einblenden'}
        onclick={toggleBook}
      >
        <span class="buch-symbol" aria-hidden="true">📖</span>
        {#if opening}<span class="eco">{opening.eco}</span> <span class="name" title={opening.nameEn}>{opening.name}</span
          >{:else}<span class="name leise">Eröffnungsbuch</span>{/if}
        <span class="pfeil" aria-hidden="true">{bookShown ? '▴' : '▾'}</span>
      </button>
      {#if bookShown}
        <Eroeffnungsbuch fen={current.fen} {active} onPlay={play} onHover={(u) => (bookHover = u)} />
      {/if}
    {:else if opening}
      <div class="eroeffnung" title={opening.nameEn}><span class="eco">{opening.eco}</span> {opening.name}</div>
    {/if}

    {#if games.length > 1}
      <label class="partiewahl">
        <span>Partie {gameIndex + 1} von {games.length}</span>
        <select value={gameIndex} onchange={(e) => selectGame(Number((e.target as HTMLSelectElement).value))}>
          {#each games as g, i}
            <option value={i}>{gameTitle(g.headers, i)}</option>
          {/each}
        </select>
      </label>
      {#if source && doc?.art !== 'sammlung'}
        <button class="sammlung-speichern" onclick={saveCollection} disabled={saveBusy}>Alle {games.length} Partien als Sammlung speichern</button>
      {/if}
    {/if}

    {#each warnings as w}<p class="warnung">{w}</p>{/each}

    {#if !hidden}
    <div class="engine">
      <label class="schalter">
        <input type="checkbox" checked={settings.engineOn} onchange={toggleEngine} />
        <span>Engine-Analyse</span>
      </label>
      {#if settings.engineOn}
        {#if engineError}
          <p class="warnung">Fehler: {engineError}</p>
        {:else if view.mate}
          <p class="eval"><strong>Schachmatt</strong></p>
        {:else if view.stalemate}
          <p class="eval"><strong>Patt</strong></p>
        {:else if view.end}
          <p class="eval"><strong>Remis</strong> (ungenügendes Material)</p>
        {:else}
          <p class="eval">
            <strong class="wert">{evaluation?.fen === current.fen ? formatEval(evaluation) : '…'}</strong>
            <span class="leise">Tiefe {evaluation?.fen === current.fen ? evaluation.depth : 0}/{MAX_DEPTH}</span>
          </p>
          <p class="pv" aria-label="Beste Fortsetzung">
            {#each pvLine as step, i}
              <button class="pvzug" onclick={() => playPv(i)} title="Bis hierher übernehmen">{step.text}</button>{' '}
            {/each}
          </p>
        {/if}
      {/if}
    </div>

    {/if}

    <CapturedPieces fen={view.fen} />

    <label class="schalter verbergen">
      <input type="checkbox" checked={hidden} onchange={toggleHidden} />
      <span>Notation ausblenden (Aufgaben lösen)</span>
    </label>

    {#if hidden}
      <div class="notation versteckt" aria-label="Notation ausgeblendet">
        {#if view.end || (feedback?.ok && !current.children[0])}
          <p>Notation, Kommentare und Engine sind ausgeblendet.</p>
        {:else}
          <p>
            Notation, Kommentare und Engine sind ausgeblendet. Finde den besten Zug auf dem Brett,
            {view.turn === 'white' ? 'Weiß' : 'Schwarz'} ist am Zug.
          </p>
        {/if}
        {#if feedback}
          <p class="rueckmeldung" class:falsch={!feedback.ok} role="status" aria-live="polite">{feedback.text}</p>
        {:else if current !== tree.root}
          <p class="leise">Halbzug {current.ply - tree.root.ply} der Lösung</p>
        {/if}
      </div>
    {:else}
    <div class="notation baum" bind:this={notationEl} aria-label="Notation">
      {#if view.tokens.length === 0}
        <p class="leer">Noch keine Züge. Ziehe auf dem Brett oder lade eine Partie.</p>
      {:else}
        {#each view.tokens as t}
          {#if t.kind === 'move'}
            {#if t.number}<span class="nummer" class:var={t.depth > 0}>{t.number}</span>{/if}<button
              class="zug"
              class:var={t.depth > 0}
              class:aktuell={t.node.id === current.id}
              onclick={() => goto(t.node)}>{t.label}</button
            >{' '}
          {:else if t.kind === 'comment'}
            <span class="kommentar" class:var={t.depth > 0}>{t.text}</span>{' '}
          {:else if t.kind === 'open'}
            <span class="klammer" class:block={t.depth === 1}>(</span>
          {:else}
            <span class="klammer">)</span>{' '}
          {/if}
        {/each}
      {/if}
    </div>
    {/if}

    {@render navi('navi-panel')}

    {#if !hidden}
    <div class="bemerkung" aria-label="Bemerkung">
      {#if current !== tree.root}
        <div class="zeichen" role="group" aria-label="Zeichen zum Zug">
          {#each MOVE_NAGS as n}
            <button
              class:aktiv={bem.nags.includes(n)}
              aria-pressed={bem.nags.includes(n)}
              title={NAG_TITLES[n]}
              onclick={() => toggleNag(n)}>{NAG_SYMBOLS[n]}</button
            >
          {/each}
        </div>
      {/if}
      <textarea
        rows="2"
        placeholder={current === tree.root ? 'Bemerkung zur Partie (vor dem ersten Zug)' : 'Bemerkung zu diesem Zug'}
        aria-label={current === tree.root ? 'Bemerkung zur Partie' : 'Bemerkung zum Zug ' + (current.san ?? '')}
        value={bem.text}
        oninput={(e) => setComment((e.currentTarget as HTMLTextAreaElement).value)}
      ></textarea>
    </div>
    {/if}

    {#if current !== tree.root && !hidden}
      <div class="variante">
        {#if !tree.isMainline(current)}
          <button onclick={promoteCurrent}>Variante nach oben</button>
        {/if}
        <button onclick={removeCurrent}>Zug und Folgezüge löschen</button>
      </div>
    {/if}

    <div class="knoepfe">
      <button onclick={() => (showImport = true)}>Partie laden (PGN / FEN)</button>
      <button onclick={() => (showEditor = true)}>Stellung aufbauen</button>
      <button
        onclick={() => onPlayFrom(tree.root.fen, tree.path(current).map((n) => n.uci!))}
        disabled={view.end}
        title="Ab dieser Stellung gegen den Computer spielen">Gegen Computer weiterspielen</button
      >
      <button onclick={copyPgn}>PGN kopieren</button>
      <button onclick={downloadPgn}>PGN herunterladen</button>
      <button class="breit" onclick={newBoard}>Neues Brett</button>
    </div>
    {#if copied}<p class="leise" role="status">{copied}</p>{/if}
  </aside>
</main>

{#if saveDialog}
  <div class="overlay" role="presentation">
    <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="save-title" tabindex="-1" onkeydown={(e) => e.key === 'Escape' && (saveDialog = undefined)}>
    <form
      onsubmit={(e) => {
        e.preventDefault();
        if (saveDialog) void saveToServer(saveDialog.titel, saveDialog.asNew);
      }}
    >
      <h2 id="save-title">{saveDialog.asNew ? 'Speichern unter' : 'Analysebrett speichern'}</h2>
      {#if saveError}<p class="warnung" role="alert">{saveError}</p>{/if}
      <label class="feld">
        <span>Titel</span>
        <!-- svelte-ignore a11y_autofocus -->
        <input bind:value={saveDialog.titel} maxlength="200" autofocus />
      </label>
      <p class="leise">Gespeichert wird die ganze Analyse mit allen Varianten und Kommentaren. Du findest sie unter „Meine Partien“.</p>
      <div class="zeile">
        <span class="spacer"></span>
        <button type="button" class="leise" onclick={() => (saveDialog = undefined)}>Abbrechen</button>
        <button type="submit" class="haupt" disabled={saveBusy}>{saveBusy ? 'Speichert …' : 'Speichern'}</button>
      </div>
    </form>
    </div>
  </div>
{/if}

{#if showEditor}
  <StellungsEditor fen={current.fen} {orientation} onDone={editorFertig} onCancel={() => (showEditor = false)} />
{/if}
{#if showImport}
  <div class="overlay" role="presentation">
    <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="imp-title" tabindex="-1" onkeydown={(e) => e.key === 'Escape' && (showImport = false)}>
      <h2 id="imp-title">Partie laden</h2>
      {#if importError}<p class="warnung" role="alert">{importError}</p>{/if}
      <label class="feld">
        <span>PGN einfügen</span>
        <textarea bind:value={pgnText} rows="8" placeholder={'[White "…"]\n[Black "…"]\n\n1. e4 e5 2. Sf3 Sc6 3. Lb5 …'} spellcheck="false"></textarea>
      </label>
      <div class="zeile">
        <button class="haupt" onclick={importText} disabled={!pgnText.trim()}>PGN laden</button>
        <label class="datei">
          <input type="file" accept=".pgn,.txt,application/x-chess-pgn,text/plain" onchange={importFile} />
          <span>oder .pgn-Datei wählen …</span>
        </label>
      </div>
      <p class="leise">Die Datei wird nur in deinem Browser gelesen und nicht hochgeladen. Englische und deutsche Figurenbuchstaben werden erkannt.</p>
      <label class="feld">
        <span>Oder Stellung als FEN</span>
        <input bind:value={fenText} placeholder="rnbqkbnr/pppppppp/8/8/4P3/8/PPPP1PPP/RNBQKBNR b KQkq - 0 1" spellcheck="false" />
      </label>
      <div class="zeile">
        <button onclick={importFen} disabled={!fenText.trim()}>Stellung laden</button>
        <span class="spacer"></span>
        <button class="leise" onclick={() => (showImport = false)}>Schließen</button>
      </div>
    </div>
  </div>
{/if}

{#if promotion}
  <PromotionDialog color={view.turn} onPick={onPromotion} />
{/if}

<style>
  .dokument {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.4rem 0.75rem;
    padding-bottom: 0.6rem;
    border-bottom: 1px solid var(--rand);
  }
  .dok-titel {
    font-weight: 600;
    min-width: 0;
    overflow-wrap: anywhere;
  }
  .ungespeichert {
    color: var(--akzent);
    margin-left: 0.3em;
  }
  .dok-knoepfe {
    display: flex;
    gap: 0.35rem;
    flex-wrap: wrap;
  }
  .dok-knoepfe button,
  .dok-knoepfe .knopf {
    font-size: 0.85rem;
    padding: 0.3rem 0.6rem;
  }
  .mit-leiste {
    display: flex;
    gap: 8px;
    align-items: stretch;
  }
  .brett-innen {
    flex: 1;
    min-width: 0;
  }
  .kopfdaten .leise,
  .leise {
    color: var(--leise);
    font-size: 0.88rem;
  }
  .eroeffnung {
    font-size: 0.92rem;
    line-height: 1.3;
  }
  button.eroeffnung {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    width: 100%;
    text-align: left;
    padding: 0.35rem 0.5rem;
    border: 1px solid var(--rand);
    border-radius: 7px;
    background: var(--feld);
    font-weight: 400;
  }
  button.eroeffnung.offen {
    background: var(--akzent-hell);
    border-color: var(--akzent);
  }
  button.eroeffnung .name {
    flex: 1;
    font-weight: 600;
    color: var(--text);
  }
  button.eroeffnung .name.leise {
    font-weight: 400;
    color: var(--leise);
  }
  button.eroeffnung .pfeil {
    color: var(--leise);
  }
  .eco {
    font: 600 0.8rem ui-monospace, monospace;
    background: var(--akzent-hell);
    border-radius: 4px;
    padding: 0.05rem 0.35rem;
  }
  .sammlung-speichern {
    font-size: 0.85rem;
    padding: 0.3rem 0.6rem;
    justify-self: start;
  }
  .partiewahl {
    display: grid;
    gap: 0.25rem;
    font-size: 0.9rem;
  }
  .partiewahl {
    min-width: 0;
  }
  .partiewahl select {
    font: inherit;
    padding: 0.35rem;
    width: 100%;
    min-width: 0;
    text-overflow: ellipsis;
  }
  .warnung {
    background: #fbebeb;
    color: #8a1c1c;
    padding: 0.4rem 0.6rem;
    border-radius: 6px;
    margin: 0;
    font-size: 0.9rem;
  }
  .engine {
    border: 1px solid var(--rand);
    border-radius: 7px;
    padding: 0.5rem 0.6rem;
    background: var(--feld);
  }
  .schalter {
    display: flex;
    gap: 0.5rem;
    align-items: center;
    font-weight: 600;
  }
  .eval {
    margin: 0.35rem 0 0.15rem;
    display: flex;
    gap: 0.6rem;
    align-items: baseline;
  }
  .eval .wert {
    font-size: 1.3rem;
    font-variant-numeric: tabular-nums;
  }
  .pv {
    margin: 0;
    font-size: 0.92rem;
    line-height: 1.6;
  }
  .pvzug {
    border: 0;
    background: none;
    padding: 0 0.1rem;
    color: var(--text);
  }
  .pvzug:hover {
    background: var(--akzent-hell);
  }
  .baum {
    padding: 0.5rem 0.6rem;
    line-height: 1.75;
    max-height: 320px;
  }
  .nummer {
    color: var(--leise);
    margin-right: 0.15rem;
  }
  .zug {
    border: 0;
    padding: 0 0.2rem;
    background: none;
    color: var(--text);
    font-weight: 600;
    border-radius: 4px;
  }
  .zug.var,
  .nummer.var {
    font-weight: 400;
    color: var(--leise);
    font-size: 0.93rem;
  }
  .zug.aktuell {
    background: var(--akzent);
    color: #fff;
  }
  .zug:hover:not(.aktuell) {
    background: var(--akzent-hell);
  }
  .kommentar {
    color: #2b6cb0;
    font-style: italic;
    font-size: 0.92rem;
  }
  .klammer {
    color: var(--leise);
  }
  .klammer.block::before {
    content: '';
    display: block;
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
  /* Steuerleiste unter dem Brett auf Handy und Tablet (Touch) sowie auf schmalen Bildschirmen;
     dort entfällt die in der Seitenleiste */
  .navi-brett {
    display: none;
  }
  @media (max-width: 900px), (pointer: coarse) {
    .navi-brett {
      display: grid;
      margin-top: 0.5rem;
    }
    .navi-brett button {
      font-size: 1.35rem;
      padding: 0.55rem 0;
      background: var(--karte);
    }
    .navi-panel {
      display: none;
    }
    /* Brett so begrenzen, dass die Steuerleiste darunter noch ins Bild passt (Tablet quer) */
    .brett {
      max-width: min(100%, var(--brett-groesse, calc(100svh - 9.5rem)));
      width: 100%;
      justify-self: center;
    }
  }
  .verbergen {
    font-size: 0.92rem;
  }
  .notation.versteckt {
    display: grid;
    align-content: start;
    gap: 0.5rem;
  }
  .notation.versteckt p {
    margin: 0;
  }
  .rueckmeldung {
    font-weight: 700;
    color: var(--akzent);
  }
  .rueckmeldung.falsch {
    color: #c0392b;
  }
  .bemerkung {
    display: grid;
    gap: 0.4rem;
  }
  .bemerkung textarea {
    width: 100%;
    resize: vertical;
    font: inherit;
    font-size: 0.92rem;
    padding: 0.4rem 0.5rem;
    border: 1px solid var(--rand);
    border-radius: 6px;
    background: var(--feld);
    color: var(--text);
  }
  .zeichen {
    display: flex;
    gap: 0.3rem;
    flex-wrap: wrap;
  }
  .zeichen button {
    min-width: 2.4rem;
    padding: 0.25rem 0.5rem;
    font-weight: 700;
  }
  .zeichen button.aktiv {
    background: var(--akzent);
    border-color: var(--akzent);
    color: #fff;
  }
  .variante {
    display: flex;
    gap: 0.4rem;
    flex-wrap: wrap;
  }
  .variante button {
    font-size: 0.85rem;
    padding: 0.35rem 0.6rem;
  }
  .overlay {
    position: fixed;
    inset: 0;
    background: rgb(0 0 0 / 0.5);
    display: grid;
    place-items: center;
    z-index: 40;
    padding: 1rem;
  }
  .dialog {
    background: var(--karte);
    color: var(--text);
    border-radius: 12px;
    padding: 1.25rem 1.5rem;
    width: min(620px, 100%);
    max-height: 92vh;
    overflow-y: auto;
    display: grid;
    gap: 0.7rem;
  }
  .dialog h2 {
    margin: 0;
  }
  .feld {
    display: grid;
    gap: 0.3rem;
    font-weight: 600;
  }
  .feld textarea,
  .feld input {
    font: 0.9rem ui-monospace, monospace;
    padding: 0.5rem;
    border: 1px solid var(--rand);
    border-radius: 6px;
    background: var(--feld);
    color: var(--text);
    width: 100%;
  }
  .zeile {
    display: flex;
    gap: 0.6rem;
    align-items: center;
    flex-wrap: wrap;
  }
  .spacer {
    flex: 1;
  }
  .datei {
    position: relative;
    cursor: pointer;
    color: var(--akzent);
    text-decoration: underline;
  }
  .datei input {
    position: absolute;
    inset: 0;
    opacity: 0;
    cursor: pointer;
    width: 100%;
  }
  .datei:has(input:focus-visible) {
    outline: 3px solid var(--fokus);
  }
</style>
