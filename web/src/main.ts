import { mount } from 'svelte';
import 'chessground/assets/chessground.base.css';
import 'chessground/assets/chessground.cburnett.css';
import './app.css';
import App from './App.svelte';
import GastApp from './GastApp.svelte';

// Einladungslink (?spiel=…): Gast sieht nur diese eine Partie, ohne Anmeldung.
const gast = document.querySelector<HTMLMetaElement>('meta[name="gast"]')?.content;
const target = document.getElementById('app')!;
if (gast) mount(GastApp, { target, props: { token: gast } });
else mount(App, { target });
