#!/usr/bin/env node
/*
 * Parti degli E2E (ADR-0027): elenco degli spec da passare a Playwright, per la CI divisa in parti
 * parallele e per l'esecuzione locale di una parte (`npx playwright test $(node tests/E2E/parti.mjs parte-2)`).
 *
 * Ogni parte gira su un database nuovo, quindi comincia sempre da m2-panel (configura la MFA del
 * proprietario demo, che gli altri spec usano) e tiene insieme gli spec che dipendono l'uno dall'altro:
 * - p12-pannello e p12-piattaforma dopo p11 (seconda struttura demo, cliente invitato, permesso di
 *   amministratore);
 * - pre-pilot-flows per ultimo nella sua parte: lascia il tenant demo in OFFBOARDING.
 * Playwright esegue i file in ordine alfabetico, quindi l'ordine dentro una parte resta quello della serie
 * completa. Le parti sono bilanciate sui tempi della serie completa (circa 8–9 minuti ciascuna in locale).
 *
 * `veloce` è la serie che gira su ogni PR: accesso e configurazione (m2), prenotazione dell'ospite (m3),
 * pannello (m9). Con `--check` controlla che ogni spec stia in almeno una parte della serie completa.
 */
import { readdirSync } from 'node:fs';

const PARTI = {
    veloce: ['m2-panel', 'm3-guest-booking', 'm9-panel'],
    'parte-1': ['m2-panel', 'm3-guest-booking', 'm4-stripe-checkout', 'm5-quote', 'm6-acceptance', 'm6-dispositivo-ricordato', 'm6-password'],
    'parte-2': ['m2-panel', 'm8-quality', 'm9-panel', 'pre-pilot-flows'],
    'parte-3': ['m2-panel', 'p10-prenota-dal-sito', 'p11-piattaforma', 'p12-piattaforma'],
    'parte-4': ['m2-panel', 'p11-piattaforma', 'p12-pannello'],
};

/** Spec che non fanno parte della serie: screenshot "prima/dopo" che girano solo a richiesta. */
const SOLO_A_RICHIESTA = ['p12-cattura', 'p13-cattura-aree'];

const arg = process.argv[2];

if (arg === '--check') {
    const complete = new Set(Object.entries(PARTI).filter(([name]) => name !== 'veloce').flatMap(([, specs]) => specs));
    const files = readdirSync(new URL('.', import.meta.url)).filter((file) => file.endsWith('.spec.ts')).map((file) => file.replace(/\.spec\.ts$/, ''));
    const missing = files.filter((spec) => !complete.has(spec) && !SOLO_A_RICHIESTA.includes(spec));
    const unknown = [...new Set(Object.values(PARTI).flat())].filter((spec) => !files.includes(spec));

    if (missing.length > 0 || unknown.length > 0) {
        console.error(`Spec senza parte: ${missing.join(', ') || '-'}; spec inesistenti nelle parti: ${unknown.join(', ') || '-'}`);
        process.exit(1);
    }

    console.log(`Tutti gli spec (${files.length}) stanno in una parte.`);
    process.exit(0);
}

const specs = PARTI[arg];

if (specs === undefined) {
    console.error(`Parte sconosciuta: ${arg ?? '(nessuna)'}. Parti: ${Object.keys(PARTI).join(', ')}`);
    process.exit(1);
}

console.log(specs.map((spec) => `tests/E2E/${spec}.spec.ts`).join(' '));
