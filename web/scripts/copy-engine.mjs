// Kopiert die Stockfish-Lite-Engine (single-threaded) in den Webspace-Ordner.
import { copyFileSync, mkdirSync } from 'node:fs';

const src = new URL('../node_modules/stockfish/', import.meta.url);
const dst = new URL('../../src/schach/engine/', import.meta.url);
mkdirSync(dst, { recursive: true });
for (const f of ['bin/stockfish-19-lite-single.js', 'bin/stockfish-19-lite-single.wasm', 'Copying.txt']) {
  copyFileSync(new URL(f, src), new URL(f.split('/').pop() === 'Copying.txt' ? 'COPYING.txt' : f.split('/').pop(), dst));
}
console.log('Engine kopiert nach src/schach/engine/');
