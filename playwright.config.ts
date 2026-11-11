import { defineConfig, devices } from '@playwright/test';

import { E2E_BASE_URL, E2E_ENV, E2E_PORT } from './tests/E2E/support/environment';
import { useHerd } from './tests/E2E/support/herd';

/**
 * Test E2E (ADR-0006: Playwright; ADR-0027: CI divisa in parti e Herd in locale).
 * Database e server dedicati (tests/E2E/support/environment.ts): il database di sviluppo resta intatto.
 * Server: in locale su Windows quello di Herd, che il global setup configura sulla porta 8001
 * (support/herd.ts); altrimenti (CI, E2E_SERVER=php) `php -S`, avviato da Playwright.
 * In CI anche il report HTML (storage/e2e-report), artefatto del workflow insieme a screenshot e axe.
 */
export default defineConfig({
    testDir: 'tests/E2E',
    globalSetup: './tests/E2E/global-setup.ts',
    globalTeardown: './tests/E2E/global-teardown.ts',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 120_000,
    expect: { timeout: 10_000 },
    reporter: process.env.CI ? [['list'], ['html', { open: 'never', outputFolder: 'storage/e2e-report' }]] : [['list']],
    use: {
        baseURL: E2E_BASE_URL,
        locale: 'it-IT',
        timezoneId: 'Europe/Rome',
        trace: 'retain-on-failure',
        ...devices['Desktop Chrome'],
    },
    webServer: useHerd() ? undefined : {
        // server.php di Laravel usa la cartella corrente come public/.
        command: `php -S 127.0.0.1:${E2E_PORT} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        cwd: 'public',
        url: `${E2E_BASE_URL}/up`,
        env: E2E_ENV,
        // Mai riusare un server già avviato: potrebbe puntare al database di sviluppo.
        reuseExistingServer: false,
        timeout: 60_000,
    },
});
