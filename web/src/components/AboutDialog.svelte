<script lang="ts">
  interface Props {
    onClose: () => void;
  }
  let { onClose }: Props = $props();
  const version = __APP_VERSION__;
</script>

<div class="overlay" role="presentation" onclick={onClose}>
  <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="about-title" tabindex="-1" onclick={(e) => e.stopPropagation()} onkeydown={(e) => e.key === 'Escape' && onClose()}>
    <h2 id="about-title">Über diese Seite</h2>
    <p>Schach gegen den Computer und Partieanalyse – direkt im Browser, ohne Anmeldung. Version {version}.</p>
    <h3>Datenschutz</h3>
    <p>
      Partien und Analysen werden ausschließlich in deinem Browser berechnet; geladene PGN-Dateien werden nicht
      hochgeladen. Es werden keine Cookies gesetzt, keine Tracker oder externen Dienste geladen. Deine Einstellungen und
      die zuletzt bearbeitete Analyse speichert nur dein Browser.
    </p>
    <h3>Verwendete freie Software</h3>
    <ul>
      <li><a href="https://github.com/official-stockfish/Stockfish" target="_blank" rel="noopener">Stockfish</a> (GPL-3.0) als Web-Version von <a href="https://github.com/nmrugg/stockfish.js" target="_blank" rel="noopener">stockfish.js</a></li>
      <li><a href="https://github.com/lichess-org/chessground" target="_blank" rel="noopener">chessground</a> (GPL-3.0) für das Brett</li>
      <li><a href="https://github.com/niklasf/chessops" target="_blank" rel="noopener">chessops</a> (GPL-3.0) für die Schachregeln</li>
      <li>Figuren „cburnett“ von Colin M.L. Burnett (GPL-2.0-or-later)</li>
    </ul>
    <p class="leise">Diese Seite steht als Ganzes unter der GPL-3.0.</p>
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
