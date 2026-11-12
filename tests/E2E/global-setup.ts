import { execSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, rmSync } from 'node:fs';

import { demoToday } from './support/dates';
import { E2E_BASE_URL, E2E_ENV } from './support/environment';
import { HERD_SITE_FILE, startHerdServer, useHerd } from './support/herd';
import { SCREENSHOT_DIR } from './support/screenshots';
import { resetSharedState } from './support/state';

/** File della configurazione in cache di Laravel (`php artisan config:cache`). */
const CONFIG_CACHE = 'bootstrap/cache/config.php';

/**
 * Database E2E dedicato (booking_engine_e2e) appena rigenerato: migrate:fresh con app_migrator
 * (l'unico ruolo che può farlo), poi il seeder demo con app_runtime. La password del proprietario
 * demo è casuale e il seeder la stampa una sola volta: la si legge dall'output e passa ai test
 * tramite l'ambiente. Il database di sviluppo non viene toccato.
 */
export default async function globalSetup(): Promise<void> {
    // Prima di tutto: con la configurazione in cache Laravel non legge più le variabili d'ambiente, quindi
    // ignorerebbe quelle degli E2E e il server (Herd o php -S) userebbe il database di sviluppo.
    if (existsSync(CONFIG_CACHE)) {
        throw new Error(
            `Configurazione in cache (${CONFIG_CACHE}): le variabili dell'ambiente E2E verrebbero ignorate e il server ` +
                'userebbe il database di sviluppo. Esegui "php artisan config:clear" e rilancia gli E2E.',
        );
    }

    const env = artisan(['env']);

    if (!/\blocal\b/.test(env)) {
        throw new Error(`I test E2E girano solo con APP_ENV=local (trovato: ${env.trim()})`);
    }

    // Prima di cancellare qualcosa: la connessione deve puntare al database E2E, mai a quello di sviluppo.
    const database = artisan(['config:show', 'database.connections.pgsql.database']);

    if (!database.includes(E2E_ENV.DB_DATABASE ?? '') || !(E2E_ENV.DB_DATABASE ?? '').endsWith('_e2e')) {
        throw new Error(`La connessione non punta al database E2E (${E2E_ENV.DB_DATABASE}): nessuna modifica.`);
    }

    if (existsSync('public/hot')) {
        throw new Error('Ferma "npm run dev": i test E2E usano gli asset di "npm run build" (public/hot presente).');
    }

    // Server di Herd (support/herd.ts): la porta deve essere libera, come con `php -S` (mai riusare un server
    // già avviato, potrebbe puntare al database di sviluppo). Un file rimasto da un'esecuzione interrotta è nostro.
    if (useHerd() && !existsSync(HERD_SITE_FILE) && (await answers(`${E2E_BASE_URL}/up`))) {
        throw new Error(`La porta di ${E2E_BASE_URL} è già occupata: ferma l'altro server prima degli E2E.`);
    }

    artisan(['migrate:fresh', '--database=pgsql_migrator', '--force']);
    // Il seeder crea pagamenti con il gateway finto anche per la spec con Stripe; l'account vero si collega dopo.
    const output = artisan(['db:seed', '--class=DemoSeeder', '--force'], { PAYMENT_GATEWAY: 'fake' });
    const password = /:\s*(\S+)\s*$/m.exec(output.split('\n').find((line) => line.includes('mostrata una sola volta')) ?? '')?.[1];

    if (password === undefined) {
        throw new Error('Password del proprietario demo non trovata nell\'output del seeder.');
    }

    process.env.E2E_DEMO_PASSWORD = password;
    // Stato condiviso nuovo (support/state.ts): niente segreto MFA di esecuzioni precedenti.
    resetSharedState({ E2E_DEMO_PASSWORD: password });

    // Issue #92: seeder e test devono contare i giorni dallo stesso "oggi" (fuso della struttura demo).
    const referenceDate = /(\d{4}-\d{2}-\d{2})\s*$/m.exec(output.split('\n').find((line) => line.includes('Data di riferimento')) ?? '')?.[1];

    if (referenceDate !== demoToday()) {
        throw new Error(`Data di riferimento del seeder (${referenceDate ?? 'assente'}) diversa da quella dei test (${demoToday()}): fusi non allineati.`);
    }

    // Spec di M4 con Stripe: il tenant demo appena rigenerato riusa un account connesso già completato.
    const stripeAccount = process.env.E2E_STRIPE_ACCOUNT;

    if (stripeAccount !== undefined && /^acct_[A-Za-z0-9]+$/.test(stripeAccount)) {
        artisan(['stripe:demo-account', `--account=${stripeAccount}`]);
    }

    // Limite di frequenza della prenotazione pubblica (10 ogni 10 minuti per IP): tutti gli spec arrivano da
    // 127.0.0.1, quindi due esecuzioni ravvicinate lo esaurirebbero. Si azzera solo quel contatore, nella
    // cache con il prefisso E2E (chiave della middleware throttle: md5(nome + chiave del limite)).
    const limiterKey = createHash('md5').update('public-bookingpublic-booking:ip:127.0.0.1').digest('hex');
    artisan(['cache:forget', limiterKey]);
    artisan(['cache:forget', `${limiterKey}:timer`]);

    // Stesso motivo per "password dimenticata" (6.11: 3 richieste all'ora per email, 10 per IP), usata da
    // m6-password, e per l'accettazione degli inviti (11.3 e 12.8: 10 all'ora per IP), usata da p11 e p12:
    // chiavi del RateLimiter con l'hash dell'email del proprietario demo e dell'IP.
    const sha256 = (value: string) => createHash('sha256').update(value).digest('hex');

    for (const key of [
        `password-reset:email:${sha256('proprietario.demo@example.test')}`,
        `password-reset:ip:${sha256('127.0.0.1')}`,
        `invitation-accept:ip:${sha256('127.0.0.1')}`,
    ]) {
        artisan(['cache:forget', key]);
        artisan(['cache:forget', `${key}:timer`]);
    }

    rmSync(SCREENSHOT_DIR, { recursive: true, force: true });
    mkdirSync(SCREENSHOT_DIR, { recursive: true });

    if (useHerd()) {
        await startHerdServer(E2E_BASE_URL);
    }
}

async function answers(url: string): Promise<boolean> {
    try {
        await fetch(url, { signal: AbortSignal.timeout(2_000) });

        return true;
    } catch {
        return false;
    }
}

function artisan(args: string[], env: Record<string, string> = {}): string {
    // Argomenti costanti di questo file: nessun input esterno nella riga di comando.
    return execSync(['php', 'artisan', ...args, '--no-ansi'].join(' '), { encoding: 'utf8', env: { ...process.env, ...E2E_ENV, ...env } });
}
