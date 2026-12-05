// Entfernt alte Build-Ergebnisse, damit keine veralteten Hash-Dateien liegen bleiben.
import { rmSync } from 'node:fs';
rmSync(new URL('../../src/schach/assets/', import.meta.url), { recursive: true, force: true });
rmSync(new URL('../../src/schach/app.html', import.meta.url), { force: true });
