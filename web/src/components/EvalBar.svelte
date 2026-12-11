<script lang="ts">
  import { whiteWinShare, formatEval, type Evaluation } from '../lib/analyzer';

  interface Props {
    evaluation?: Evaluation;
    orientation: 'white' | 'black';
    /** Partie beendet: Balken zeigt das Ergebnis */
    ende?: 'white' | 'black' | 'remis';
  }
  let { evaluation, orientation, ende }: Props = $props();
  const share = $derived(ende === 'white' ? 1 : ende === 'black' ? 0 : ende === 'remis' ? 0.5 : whiteWinShare(evaluation));
  const label = $derived(ende === 'white' ? '1-0' : ende === 'black' ? '0-1' : ende === 'remis' ? '½' : formatEval(evaluation));
</script>

<div class="bar" class:schwarz-unten={orientation === 'black'} role="meter" aria-label="Bewertung" aria-valuemin="0" aria-valuemax="100" aria-valuenow={Math.round(share * 100)} aria-valuetext={label} title="Bewertung {label}">
  <div class="weiss" style="height:{share * 100}%"></div>
  <span class="wert" class:oben={share < 0.5}>{evaluation || ende ? label.replace(/^\+/, '') : ''}</span>
</div>

<style>
  .bar {
    position: relative;
    width: 22px;
    align-self: stretch;
    min-height: 100px;
    background: #403d39;
    border-radius: 4px;
    overflow: hidden;
    display: flex;
    flex-direction: column-reverse;
    flex: none;
  }
  .bar.schwarz-unten {
    flex-direction: column;
  }
  .weiss {
    background: #f4f4f4;
    transition: height 0.4s ease;
  }
  .wert {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 4px;
    font-size: 10px;
    font-weight: 700;
    text-align: center;
    color: #403d39;
    writing-mode: horizontal-tb;
    letter-spacing: -0.03em;
  }
  .wert.oben {
    bottom: auto;
    top: 4px;
    color: #f4f4f4;
  }
  .schwarz-unten .wert {
    bottom: auto;
    top: 4px;
  }
  .schwarz-unten .wert.oben {
    top: auto;
    bottom: 4px;
  }
  /* Handy: schmaler Balken, damit das Brett groß bleibt */
  @media (max-width: 600px) {
    .bar {
      width: 16px;
    }
    .wert {
      font-size: 8px;
      letter-spacing: -0.06em;
    }
  }
</style>
