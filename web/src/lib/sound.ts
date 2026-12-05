/**
 * Klänge per Web Audio API erzeugt – keine Audiodateien, keine Lizenzfragen.
 */
let ctx: AudioContext | undefined;
export let soundOn = true;
export const setSound = (on: boolean) => {
  soundOn = on;
};

const ac = (): AudioContext | undefined => {
  if (!soundOn) return undefined;
  try {
    ctx ??= new AudioContext();
    if (ctx.state === 'suspended') void ctx.resume();
    return ctx;
  } catch {
    return undefined;
  }
};

/** Kurzes Holzklacken (gefiltertes Rauschen). */
function knock(gain: number, freq: number, dur = 0.07) {
  const a = ac();
  if (!a) return;
  const len = Math.floor(a.sampleRate * dur);
  const buf = a.createBuffer(1, len, a.sampleRate);
  const d = buf.getChannelData(0);
  for (let i = 0; i < len; i++) d[i] = (Math.random() * 2 - 1) * Math.pow(1 - i / len, 4);
  const src = a.createBufferSource();
  src.buffer = buf;
  const f = a.createBiquadFilter();
  f.type = 'bandpass';
  f.frequency.value = freq;
  f.Q.value = 1.5;
  const g = a.createGain();
  g.gain.value = gain;
  src.connect(f).connect(g).connect(a.destination);
  src.start();
}

function tone(freqs: number[], dur: number, gain = 0.15) {
  const a = ac();
  if (!a) return;
  freqs.forEach((fr, i) => {
    const o = a.createOscillator();
    const g = a.createGain();
    o.type = 'sine';
    o.frequency.value = fr;
    const t0 = a.currentTime + i * dur;
    g.gain.setValueAtTime(0, t0);
    g.gain.linearRampToValueAtTime(gain, t0 + 0.02);
    g.gain.exponentialRampToValueAtTime(0.001, t0 + dur);
    o.connect(g).connect(a.destination);
    o.start(t0);
    o.stop(t0 + dur + 0.05);
  });
}

export const sounds = {
  move: () => knock(1.2, 1800),
  capture: () => {
    knock(1.6, 1200, 0.09);
    setTimeout(() => knock(1.0, 2200, 0.05), 40);
  },
  check: () => tone([880], 0.18, 0.12),
  end: () => tone([523, 659, 784], 0.16, 0.12),
  lowTime: () => tone([660], 0.1, 0.08),
};
