import { mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

import { E2E_PORT } from './environment';

/**
 * Stato condiviso tra gli spec E2E: password del proprietario demo (global-setup, poi m6-password) e
 * segreto MFA (configurato dallo spec di M2). Non vive solo in process.env: quando un test fallisce,
 * Playwright riavvia il worker e process.env torna quello del processo principale, quindi gli spec
 * successivi si saltavano tutti. Il file sta nella cartella temporanea del sistema, fuori dal
 * repository (git non lo vede), ed è solo dei test: database E2E rigenerato a ogni esecuzione.
 */
export type SharedKey = 'E2E_DEMO_PASSWORD' | 'E2E_DEMO_MFA_SECRET';

const KEYS: SharedKey[] = ['E2E_DEMO_PASSWORD', 'E2E_DEMO_MFA_SECRET'];

export const STATE_FILE = join(tmpdir(), 'booking-engine-e2e', `state-${E2E_PORT}.json`);

function read(): Partial<Record<SharedKey, string>> {
    try {
        return JSON.parse(readFileSync(STATE_FILE, 'utf8')) as Partial<Record<SharedKey, string>>;
    } catch {
        return {};
    }
}

function write(state: Partial<Record<SharedKey, string>>): void {
    mkdirSync(join(tmpdir(), 'booking-engine-e2e'), { recursive: true });
    writeFileSync(STATE_FILE, JSON.stringify(state), { encoding: 'utf8', mode: 0o600 });
}

/** global-setup: stato nuovo a ogni esecuzione, senza valori di esecuzioni precedenti. */
export function resetSharedState(initial: Partial<Record<SharedKey, string>>): void {
    rmSync(STATE_FILE, { force: true });
    write(initial);
}

/** Scrive un valore per gli spec successivi, anche in un worker riavviato. */
export function setShared(key: SharedKey, value: string): void {
    process.env[key] = value;
    write({ ...read(), [key]: value });
}

/**
 * All'avvio di uno spec nel worker: process.env prende i valori del file. Le chiavi assenti dal file si
 * tolgono, così un valore rimasto da un'esecuzione precedente non viene usato per sbaglio. Nel processo
 * principale (elenco dei test) non fa niente.
 */
export function restoreSharedState(): void {
    if (process.env.TEST_WORKER_INDEX === undefined) {
        return;
    }

    const state = read();

    for (const key of KEYS) {
        const value = state[key];

        if (value === undefined) {
            delete process.env[key];
        } else {
            process.env[key] = value;
        }
    }
}
