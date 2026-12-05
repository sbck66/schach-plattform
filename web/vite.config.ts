import { defineConfig } from 'vite';
import { svelte } from '@sveltejs/vite-plugin-svelte';
import { readFileSync } from 'node:fs';

const version = readFileSync(new URL('../src/schach/_intern/VERSION', import.meta.url), 'utf8').trim();

// Die fertige Oberfläche landet direkt im Webspace-Ordner src/schach:
// app.html (wird von index.php ausgeliefert) und assets/ mit Hash-Dateinamen.
export default defineConfig({
  base: './',
  plugins: [svelte()],
  define: { __APP_VERSION__: JSON.stringify(version) },
  build: {
    chunkSizeWarningLimit: 1000,
    outDir: '../src/schach',
    emptyOutDir: false,
    assetsDir: 'assets',
    target: 'es2020',
    rollupOptions: { input: 'app.html' },
  },
  server: { port: 5173 },
});
