import { expect, type Page, test } from '@playwright/test';

import { snap } from './support/screenshots';
import { secondsLeftInStep, totp } from './support/totp';

/*
 * M9 "Nuovo pannello" (ADR-0019), con i dati del seeder demo:
 * - 9.1 menu laterale: gruppi, contatori con la descrizione per gli screen reader, struttura e account,
 *   menu da telefono che si apre con un pulsante e si chiude con Esc o cambiando pagina;
 * - 9.2 pagina "Oggi": da fare coerente con l'API, numeri principali, arrivi e partenze, griglia dei
 *   prossimi 14 giorni con una riga per unità.
 * axe gira su ogni screenshot (support/screenshots.ts). Gira dopo m2-panel nello stesso processo
 * (MFA del proprietario demo).
 */

const OWNER_EMAIL = 'proprietario.demo@example.test';

async function signIn(page: Page): Promise<void> {
    await page.goto('/app');
    await page.getByLabel('Email').fill(OWNER_EMAIL);
    await page.getByLabel('Password').fill(process.env.E2E_DEMO_PASSWORD ?? '');
    await page.getByRole('button', { name: 'Accedi' }).click();
    await page.waitForTimeout(secondsLeftInStep() * 1000 + 500);
    await page.getByLabel('Codice a 6 cifre').fill(totp(process.env.E2E_DEMO_MFA_SECRET ?? ''));
    await page.getByRole('button', { name: 'Verifica' }).click();
    await expect(page).not.toHaveURL(/\/(login|mfa)/);
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
}

/** Numero di elementi di un elenco dell'API del pannello, con la sessione della pagina. */
async function apiCount(page: Page, path: string): Promise<number> {
    const response = await page.request.get(`/api/v1/admin${path}`, { headers: { Accept: 'application/json', Referer: page.url() } });
    expect(response.status(), path).toBe(200);

    return ((await response.json()) as { data: unknown[] }).data.length;
}

test.describe('M9 nuovo pannello', () => {
    test.skip(() => process.env.E2E_DEMO_MFA_SECRET === undefined, 'Serve la MFA configurata dallo spec di M2 nello stesso processo.');

    test('9.1: menu laterale con gruppi, contatori, struttura e account', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await signIn(page);
        const nav = page.getByRole('navigation', { name: 'Menu principale' });

        for (const group of ['Operativo', 'Impostazioni', 'Report']) {
            await expect(nav.getByText(group, { exact: true })).toBeVisible();
        }

        // I contatori seguono l'API: gli spec precedenti possono aver già gestito richieste e conflitti del seed.
        const actions = await apiCount(page, '/reservations?status[]=AWAITING_APPROVAL&status[]=CAPTURE_FAILED');
        const openConflicts = await apiCount(page, '/conflicts?status[]=OPEN&status[]=INVESTIGATING');
        const reservations = nav.getByRole('link', { name: 'Prenotazioni', exact: true });
        const conflicts = nav.getByRole('link', { name: 'Conflitti', exact: true });
        await expect(reservations).toHaveAccessibleDescription(actions > 0 ? new RegExp(`^${actions} prenotazion. aspett`) : '');
        await expect(conflicts).toHaveAccessibleDescription(openConflicts > 0 ? new RegExp(`^${openConflicts} conflitt. di calendario apert`) : '');

        await expect(page.getByTestId('tenant-name')).toHaveText('Demo Alghero');
        await expect(page.getByTestId('sidebar-property')).toBeVisible();
        await expect(page.getByRole('link', { name: /Account/ })).toContainText(OWNER_EMAIL);
        await expect(page.getByRole('button', { name: 'Esci' })).toBeVisible();

        await conflicts.click();
        await expect(conflicts).toHaveAttribute('aria-current', 'page');
        await snap(page, 'm9-menu-laterale');
    });

    test('9.2: pagina "Oggi" con da fare, numeri, arrivi e partenze e prossimi 14 giorni', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await signIn(page);
        await expect(page.getByRole('heading', { name: 'Oggi', level: 1 })).toBeVisible();
        await page.waitForLoadState('networkidle');

        const actions = await apiCount(page, '/reservations?status[]=AWAITING_APPROVAL&status[]=CAPTURE_FAILED');
        const openConflicts = await apiCount(page, '/conflicts?status[]=OPEN&status[]=INVESTIGATING');
        const todo = page.getByRole('heading', { name: /^Da fare/, level: 2 });
        await expect(todo).toBeVisible();
        if (actions + openConflicts === 0) {
            await expect(page.getByTestId('today-all-clear')).toBeVisible();
        } else {
            await expect(page.getByTestId('today-todo').first()).toBeVisible();
            expect(await page.getByTestId('today-todo').count()).toBeGreaterThanOrEqual(Math.min(actions + openConflicts, 6));
        }

        for (const kpi of ['kpi-arrivals', 'kpi-departures', 'kpi-occupancy', 'kpi-revenue']) {
            await expect(page.getByTestId(kpi)).toBeVisible();
        }
        await expect(page.getByTestId('kpi-occupancy')).toContainText('%');
        await expect(page.getByRole('heading', { name: 'Arrivi e partenze', level: 2 })).toBeVisible();

        // Una riga per unità, 14 giorni.
        const grid = page.getByTestId('today-grid');
        await expect(grid.locator('tbody tr').first()).toBeVisible();
        await expect(grid.locator('thead th')).toHaveCount(15);
        await expect(grid.getByRole('rowheader', { name: 'Trilocale Giardino' })).toBeVisible();
        await snap(page, 'm9-oggi');

        if (actions + openConflicts > 0) {
            await page.getByTestId('today-todo').first().getByRole('link').click();
            await expect(page.getByRole('heading', { level: 1 })).not.toHaveText('Oggi');
        }
    });

    test('9.1: da telefono il menu si apre con un pulsante e si chiude con Esc o cambiando pagina', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await signIn(page);
        const nav = page.getByRole('navigation', { name: 'Menu principale' });
        const toggle = page.getByRole('button', { name: 'Menu' });

        await page.goto('/app/calendario');
        await expect(nav).toBeHidden();
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');

        await toggle.click();
        await expect(nav).toBeVisible();
        await expect(page.getByRole('button', { name: 'Chiudi' })).toHaveAttribute('aria-expanded', 'true');
        await snap(page, 'm9-menu-telefono');

        await page.keyboard.press('Escape');
        await expect(nav).toBeHidden();

        await toggle.click();
        await nav.getByRole('link', { name: 'Preventivi' }).click();
        await expect(page.getByRole('heading', { name: 'Preventivi', level: 1 })).toBeVisible();
        await expect(nav).toBeHidden();
    });
});
