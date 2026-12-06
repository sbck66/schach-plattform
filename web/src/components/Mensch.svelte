<script lang="ts">
  import { onDestroy, onMount } from 'svelte';
  import MenschLokal from './MenschLokal.svelte';
  import DuellBrett from './DuellBrett.svelte';
  import { TIME_CATEGORIES, TIME_CONTROLS, timeControlById, timeControlLabel } from '../lib/levels';
  import { laden, liste as partienListe, speichern, type Partie, type PartieKopf } from '../lib/partien';
  import {
    TAGE,
    duellHeaders,
    duellPgn,
    ergebnisVon,
    erstellen,
    farbeName,
    fristText,
    liste,
    loeschen,
    modusText,
    verknuepfen,
    type Duell,
    type LokalSetup,
    type Modus,
  } from '../lib/duell';

  interface Props {
    active: boolean;
    /** gespeicherte, laufende Partie am Brett, die fortgesetzt werden soll */
    resume?: Partie;
    onResumeTaken: () => void;
    onAnalyze: (startFen: string, moves: string[], headers: Map<string, string>) => void;
  }
  let { active, resume, onResumeTaken, onAnalyze }: Props = $props();

  type Ansicht = { art: 'start' } | { art: 'lokal'; resume?: Partie; key: number } | { art: 'online'; duell: Duell };
  let ansicht = $state.raw<Ansicht>({ art: 'start' });
  let key = 0;

  // ---------- am selben Gerät ----------
  const LS = 'schach.mensch.v1';
  function gespeichertesSetup(): LokalSetup {
    try {
      return { weiss: '', schwarz: '', time: 'none', drehen: false, ...JSON.parse(localStorage.getItem(LS) ?? '{}') };
    } catch {
      return { weiss: '', schwarz: '', time: 'none', drehen: false };
    }
  }
  let setup = $state<LokalSetup>(gespeichertesSetup());
  let laufendLokal = $state.raw<PartieKopf | undefined>();

  function lokalStarten() {
    localStorage.setItem(LS, JSON.stringify(setup));
    ansicht = { art: 'lokal', key: ++key };
  }

  function lokalFortsetzen(p: Partie) {
    const st = p.stand;
    if (!st) return;
    setup = {
      weiss: st.weissName ?? p.weiss,
      schwarz: st.schwarzName ?? p.schwarz,
      time: st.time,
      drehen: !!st.drehen,
    };
    ansicht = { art: 'lokal', resume: p, key: ++key };
  }

  async function letzteFortsetzen() {
    if (!laufendLokal) return;
    try {
      lokalFortsetzen(await laden(laufendLokal.id));
    } catch (e) {
      fehler = (e as Error).message;
    }
  }

  $effect(() => {
    if (resume) {
      lokalFortsetzen(resume);
      onResumeTaken();
    }
  });

  // ---------- online ----------
  let farbe = $state<'w' | 'b' | 'zufall'>('w');
  let onlineModus = $state<Modus>('uhr');
  let onlineTime = $state('10+5');
  let tage = $state(3);
  let duelle = $state.raw<Duell[]>([]);
  let fehler = $state('');
  let erstellt = $state(false);
  let ladeFehler = $state('');

  async function einladen() {
    fehler = '';
    erstellt = true;
    try {
      const t = timeControlById(onlineTime);
      const d = await erstellen({ farbe, modus: onlineModus, minuten: t.minutes || 10, inkrement: t.increment, tage });
      ansicht = { art: 'online', duell: d };
    } catch (e) {
      fehler = (e as Error).message;
    } finally {
      erstellt = false;
    }
  }

  /** Beendete Online-Partien landen automatisch in „Meine Partien“. */
  const archiviert = new Set<number>();
  async function archivieren(d: Duell) {
    if (d.id === null || d.status !== 'beendet' || d.partieId || d.zuege.length === 0 || archiviert.has(d.id)) return;
    archiviert.add(d.id);
    try {
      const r = await speichern({
        art: 'mensch',
        titel: `${d.weiss} – ${d.schwarz} (${d.modus === 'fern' ? 'Fernschach' : 'online'})`,
        weiss: d.weiss,
        schwarz: d.schwarz,
        ergebnis: ergebnisVon(d),
        eco: '',
        eroeffnung: '',
        datum: d.geaendert.slice(0, 10),
        zuege: Math.ceil(d.zuege.length / 2),
        laufend: false,
        pgn: duellPgn(d),
      });
      await verknuepfen(d.id, r.id);
    } catch {
      archiviert.delete(d.id);
    }
  }

  async function laden_() {
    try {
      duelle = await liste();
      ladeFehler = '';
      for (const d of duelle) void archivieren(d);
    } catch (e) {
      ladeFehler = (e as Error).message;
    }
  }

  async function entfernen(d: Duell) {
    if (d.id === null) return;
    const frage =
      d.status === 'laeuft'
        ? 'Diese laufende Partie löschen? Der Einladungslink funktioniert danach nicht mehr.'
        : 'Diese Partie aus der Liste entfernen? In „Meine Partien“ bleibt sie erhalten.';
    if (!confirm(frage)) return;
    try {
      await loeschen(d.id);
      await laden_();
    } catch (e) {
      ladeFehler = (e as Error).message;
    }
  }

  function zurueck() {
    ansicht = { art: 'start' };
    void laden_();
    void lokalPruefen();
  }

  function lokalPruefen() {
    return partienListe({ laufend: true, art: 'mensch' })
      .then((l) => (laufendLokal = l.partien[0]))
      .catch(() => {});
  }

  const amZug = (d: Duell) => d.status === 'laeuft' && d.gastBeigetreten && d.amZug === d.meineFarbe;
  const gegnerName = (d: Duell) => (d.meineFarbe === 'w' ? d.schwarz : d.weiss);
  const ergebnisText = (d: Duell) =>
    d.grund === 'abgebrochen'
      ? 'abgebrochen'
      : `${d.ergebnis.replace('1/2-1/2', '½–½')} · ${d.grundText}`;

  let timer: ReturnType<typeof setInterval>;
  onMount(() => {
    void laden_();
    void lokalPruefen();
    timer = setInterval(() => {
      if (active && ansicht.art === 'start' && !document.hidden) void laden_();
    }, 15000);
  });
  onDestroy(() => clearInterval(timer));
  $effect(() => {
    if (active && ansicht.art === 'start') void laden_();
  });
</script>

{#if ansicht.art === 'lokal'}
  {#key ansicht.key}
    <MenschLokal {setup} resume={ansicht.resume} {active} onBack={zurueck} {onAnalyze} />
  {/key}
{:else if ansicht.art === 'online'}
  {#key ansicht.duell.id}
    <DuellBrett
      zugang={{ id: ansicht.duell.id ?? 0 }}
      start={ansicht.duell}
      onBack={zurueck}
      onUpdate={(d) => void archivieren(d)}
      onAnalyze={(d) => onAnalyze(d.startFen, d.zuege, duellHeaders(d))}
    />
  {/key}
{:else}
  <div class="mensch">
    <h1>Mensch gegen Mensch</h1>
    <div class="karten">
      <section class="karte" aria-labelledby="m-lokal">
        <h2 id="m-lokal">Am selben Gerät</h2>
        <p class="leise">Zwei Personen spielen abwechselnd an diesem Gerät, z. B. auf dem Tablet zwischen euch.</p>
        {#if laufendLokal}
          <div class="fortsetzen">
            <span>Laufende Partie: <strong>{laufendLokal.weiss} – {laufendLokal.schwarz}</strong></span>
            <button class="haupt" onclick={letzteFortsetzen}>Fortsetzen</button>
          </div>
        {/if}
        <label>Weiß <input bind:value={setup.weiss} placeholder="Name (optional)" maxlength="60" /></label>
        <label>Schwarz <input bind:value={setup.schwarz} placeholder="Name (optional)" maxlength="60" /></label>
        <label
          >Bedenkzeit
          <select bind:value={setup.time}>
            {#each TIME_CATEGORIES as cat}
              <optgroup label={cat === 'Ohne' ? 'Ohne Uhr' : cat}>
                {#each TIME_CONTROLS.filter((t) => t.category === cat) as t}
                  <option value={t.id}>{timeControlLabel(t)}</option>
                {/each}
              </optgroup>
            {/each}
          </select>
        </label>
        <label class="haken"><input type="checkbox" bind:checked={setup.drehen} /> Brett nach jedem Zug drehen</label>
        <button class="haupt" onclick={lokalStarten}>Partie starten</button>
      </section>

      <section class="karte" aria-labelledby="m-online">
        <h2 id="m-online">Online mit Einladungslink</h2>
        <p class="leise">
          Du bekommst einen geheimen Link für deinen Gegner. Er braucht kein Konto und sieht nur diese eine Partie.
        </p>
        <fieldset>
          <legend>Deine Farbe</legend>
          <label class="haken"><input type="radio" bind:group={farbe} value="w" /> Weiß</label>
          <label class="haken"><input type="radio" bind:group={farbe} value="b" /> Schwarz</label>
          <label class="haken"><input type="radio" bind:group={farbe} value="zufall" /> Zufall</label>
        </fieldset>
        <fieldset>
          <legend>Bedenkzeit</legend>
          <label class="haken"><input type="radio" bind:group={onlineModus} value="uhr" /> mit Schachuhr</label>
          <label class="haken"><input type="radio" bind:group={onlineModus} value="ohne" /> ohne Uhr</label>
          <label class="haken"><input type="radio" bind:group={onlineModus} value="fern" /> Fernschach (Tage pro Zug)</label>
        </fieldset>
        {#if onlineModus === 'uhr'}
          <label
            >Uhr
            <select bind:value={onlineTime}>
              {#each TIME_CATEGORIES.filter((c) => c !== 'Ohne') as cat}
                <optgroup label={cat}>
                  {#each TIME_CONTROLS.filter((t) => t.category === cat) as t}
                    <option value={t.id}>{timeControlLabel(t)}</option>
                  {/each}
                </optgroup>
              {/each}
            </select>
          </label>
        {:else if onlineModus === 'fern'}
          <label
            >Zeit pro Zug
            <select bind:value={tage}>
              {#each TAGE as t}<option value={t}>{t} {t === 1 ? 'Tag' : 'Tage'}</option>{/each}
            </select>
          </label>
          <p class="leise klein">
            Wer am Zug ist, bekommt eine E-Mail. Deine Adresse stellst du in der Verwaltung unter „Einstellungen“ ein, dein Gegner
            gibt seine beim Beitreten an. Wer die Frist überschreitet, verliert.
          </p>
        {/if}
        {#if fehler}<p class="fehler">{fehler}</p>{/if}
        <button class="haupt" onclick={einladen} disabled={erstellt}>Einladungslink erstellen</button>
      </section>
    </div>

    <section class="karte liste" aria-labelledby="m-liste">
      <h2 id="m-liste">Deine Online-Partien</h2>
      {#if ladeFehler}<p class="fehler">{ladeFehler}</p>{/if}
      {#if duelle.length === 0}
        <p class="leise">Noch keine Online-Partien.</p>
      {:else}
        <ul>
          {#each duelle as d (d.id)}
            <li class:dran={amZug(d)}>
              <button class="eintrag" onclick={() => (ansicht = { art: 'online', duell: d })}>
                <span class="wer">
                  gegen <strong>{d.gastBeigetreten ? gegnerName(d) : '(noch niemand)'}</strong>
                  <small>{' · du spielst ' + farbeName(d.meineFarbe) + ' · ' + modusText(d)}</small>
                </span>
                <span class="stand">
                  {#if d.status === 'beendet'}
                    {ergebnisText(d)}
                  {:else if !d.gastBeigetreten}
                    wartet auf Gegner
                  {:else if amZug(d)}
                    <strong>Du bist am Zug</strong>{d.frist ? ' · noch ' + fristText(d.frist - d.serverZeit) : ''}
                  {:else}
                    {gegnerName(d)} ist am Zug
                  {/if}
                  {' · ' + Math.ceil(d.zuege.length / 2) + (Math.ceil(d.zuege.length / 2) === 1 ? ' Zug' : ' Züge')}
                </span>
              </button>
              <button class="leise klein" onclick={() => entfernen(d)} aria-label="Partie löschen" title="Löschen">✕</button>
            </li>
          {/each}
        </ul>
      {/if}
    </section>
  </div>
{/if}

<style>
  .mensch {
    max-width: 980px;
    margin: 0 auto;
    padding: 1.25rem;
    width: 100%;
  }
  h1 {
    font-size: 1.4rem;
    margin: 0 0 1rem;
  }
  h2 {
    font-size: 1.1rem;
    margin: 0;
  }
  .karten {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 1rem;
    margin-bottom: 1rem;
  }
  .karte {
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
    background: var(--karte);
    border: 1px solid var(--rand);
    border-radius: 10px;
    padding: 1rem;
  }
  .karte > button.haupt {
    margin-top: auto;
  }
  .leise {
    color: var(--leise);
    margin: 0;
  }
  .klein {
    font-size: 0.85rem;
  }
  label {
    display: grid;
    gap: 0.2rem;
  }
  label.haken {
    display: flex;
    align-items: center;
    gap: 0.4rem;
  }
  input:not([type]),
  select {
    font: inherit;
    padding: 0.4rem 0.5rem;
    border: 1px solid var(--rand);
    border-radius: 6px;
    background: var(--feld);
    color: var(--text);
  }
  fieldset {
    border: 1px solid var(--rand);
    border-radius: 8px;
    display: flex;
    flex-wrap: wrap;
    gap: 0.3rem 1rem;
    margin: 0;
    padding: 0.4rem 0.7rem 0.6rem;
  }
  legend {
    padding: 0 0.3rem;
    color: var(--leise);
  }
  .fortsetzen {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.5rem 0.6rem;
    border-radius: 8px;
    background: var(--akzent-hell);
  }
  .fehler {
    color: #c0392b;
    margin: 0;
  }
  ul {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 0.4rem;
  }
  li {
    display: flex;
    gap: 0.4rem;
    align-items: stretch;
  }
  li .eintrag {
    flex: 1;
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: 0.2rem 1rem;
    text-align: left;
  }
  li.dran .eintrag {
    border-color: var(--akzent);
    background: var(--akzent-hell);
  }
  .stand {
    color: var(--leise);
  }
  li.dran .stand {
    color: var(--text);
  }
</style>
