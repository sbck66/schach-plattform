<script lang="ts">
  import { PIECE_SETS } from '../lib/settings';
  interface Props {
    onClose: () => void;
    links?: { impressum?: string; datenschutz?: string };
  }
  let { onClose, links = {} }: Props = $props();
  const source = new URL('quelltext/schach-plattform-quelltext.zip', document.baseURI).href;
  const version = __APP_VERSION__;
</script>

<div class="overlay" role="presentation" onclick={onClose}>
  <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="about-title" tabindex="-1" onclick={(e) => e.stopPropagation()} onkeydown={(e) => e.key === 'Escape' && onClose()}>
    <h2 id="about-title">Über diese Seite</h2>
    <p>Schach gegen den Computer, Partieanalyse und Eröffnungsdatenbank – direkt im Browser, ohne Anmeldung. Version {version}.</p>
    <h3>Datenschutz</h3>
    <p>
      Partien und Analysen werden ausschließlich in deinem Browser berechnet; geladene PGN-Dateien werden nicht
      hochgeladen. Es werden keine Cookies gesetzt, keine Tracker oder externen Dienste geladen. Deine Einstellungen und
      die zuletzt bearbeitete Analyse speichert nur dein Browser. Für die Eröffnungsdatenbank fragt dein Browser die
      Zugstatistik der gezeigten Stellung bei diesem Server ab; dabei wird nur die Stellung übertragen und nichts über
      dich gespeichert (abgesehen von den üblichen Zugriffsprotokollen des Webhosters).
    </p>
    <h3>Datenquellen</h3>
    <ul>
      <li>Online-Partien: <a href="https://database.lichess.org/" target="_blank" rel="noopener">Lichess-Datenbank</a> (CC0)</li>
      <li>Meisterpartien: <a href="https://theweekinchess.com/" target="_blank" rel="noopener">The Week in Chess</a></li>
      <li>Eröffnungsnamen: <a href="https://github.com/lichess-org/chess-openings" target="_blank" rel="noopener">lichess-org/chess-openings</a> (CC0), ins Deutsche übertragen</li>
    </ul>
    <h3>Verwendete freie Software</h3>
    <ul>
      <li><a href="https://github.com/official-stockfish/Stockfish" target="_blank" rel="noopener">Stockfish</a> (GPL-3.0) als Web-Version von <a href="https://github.com/nmrugg/stockfish.js" target="_blank" rel="noopener">stockfish.js</a></li>
      <li><a href="https://github.com/lichess-org/chessground" target="_blank" rel="noopener">chessground</a> (GPL-3.0) für das Brett</li>
      <li><a href="https://github.com/niklasf/chessops" target="_blank" rel="noopener">chessops</a> (GPL-3.0) für die Schachregeln</li>
      <li>
        Figurensätze:
        {#each PIECE_SETS as p, i}{p.name} ({p.credit}){i < PIECE_SETS.length - 1 ? '; ' : ''}{/each}
      </li>
    </ul>
    <p class="leise">
      Diese Seite steht als Ganzes unter der GPL-3.0. Den vollständigen Quelltext dieser Version gibt es
      <a href={source} download>hier zum Herunterladen</a>.
    </p>
    {#if links.impressum || links.datenschutz}
      <p>
        {#if links.impressum}<a href={links.impressum}>Impressum</a>{/if}
        {#if links.impressum && links.datenschutz} · {/if}
        {#if links.datenschutz}<a href={links.datenschutz}>Datenschutzerklärung</a>{/if}
      </p>
    {/if}
    <div class="actions"><button class="haupt" onclick={onClose}>Schließen</button></div>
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
    padding: 1rem;
  }
  .dialog {
    background: var(--karte);
    color: var(--text);
    border-radius: 12px;
    padding: 1.25rem 1.5rem;
    width: min(560px, 100%);
    max-height: 90vh;
    overflow-y: auto;
  }
  h2 {
    margin-top: 0;
  }
  h3 {
    font-size: 1rem;
    margin-bottom: 0.25rem;
  }
  .leise {
    color: var(--leise);
    font-size: 0.9rem;
  }
  .actions {
    text-align: right;
  }
</style>
