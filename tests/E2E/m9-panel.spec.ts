import { expect, type Page, test } from '@playwright/test';

import { snap } from './support/screenshots';
import { secondsLeftInStep, totp } from './support/totp';
import { demoToday } from './support/dates';
import { restoreSharedState } from './support/state';

// Segreto MFA e password del demo anche in un worker riavviato dopo un fallimento (support/state.ts).
restoreSharedState();

/*
 * M9 "Nuovo pannello" (ADR-0019), con i dati del seeder demo:
 * - 9.1 menu laterale: gruppi, contatori con la descrizione per gli screen reader, struttura e account,
 *   menu da telefono che si apre con un pulsante e si chiude con Esc o cambiando pagina;
 * - 9.2 pagina "Oggi": da fare coerente con l'API, numeri principali, arrivi e partenze, griglia dei
 *   prossimi 14 giorni con una riga per unità;
 * - 9.3 prenotazioni: schede per stato con i contatori dell'API, selezione con dettaglio laterale,
 *   ricerca per codice;
 * - 9.4 calendari OTA: una scheda per OTA con i due versi, procedura guidata in tre passi.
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

interface StaySummary {
    check_in: string;
    check_out: string;
    unit: { name: string };
}

/** Elenco (prima pagina) di un'API del pannello, con la sessione della pagina. */
async function apiList(page: Page, path: string): Promise<StaySummary[]> {
    const response = await page.request.get(`/api/v1/admin${path}`, { headers: { Accept: 'application/json', Referer: page.url() } });
    expect(response.status(), path).toBe(200);

    return ((await response.json()) as { data: StaySummary[] }).data;
}

test.describe('M9 nuovo pannello', () => {
    test.skip(() => process.env.E2E_DEMO_MFA_SECRET === undefined, 'Serve la MFA configurata dallo spec di M2.');

    test('9.1, 12.2: menu laterale con cinque voci, contatori, struttura e account', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await signIn(page);
        const nav = page.getByRole('navigation', { name: 'Menu principale' });

        // 12.2 (ADR-0024): cinque voci al posto dei gruppi di 9.1.
        await expect(nav.getByRole('link')).toHaveText(['Oggi', 'Calendario', /Prenotazioni/, 'Strutture', /Altro/]);

        // I contatori seguono l'API: gli spec precedenti possono aver già gestito richieste e conflitti del seed.
        const actions = await apiCount(page, '/reservations?status[]=AWAITING_APPROVAL&status[]=CAPTURE_FAILED');
        const openConflicts = await apiCount(page, '/conflicts?status[]=OPEN&status[]=INVESTIGATING');
        const reservations = nav.getByRole('link', { name: 'Prenotazioni', exact: true });
        // I conflitti sono sotto "Altro" (12.2): il loro contatore sta sulla voce "Altro".
        const more = nav.getByRole('link', { name: 'Altro', exact: true });
        await expect(reservations).toHaveAccessibleDescription(actions > 0 ? new RegExp(`^${actions} prenotazion. aspett`) : '');
        await expect(more).toHaveAccessibleDescription(openConflicts > 0 ? new RegExp(`^${openConflicts} conflitt. di calendario apert`) : /^(?!.*conflitt)/);

        await expect(page.getByTestId('tenant-name')).toHaveText('Demo Alghero');
        await expect(page.getByTestId('sidebar-property')).toBeVisible();
        await expect(page.getByRole('link', { name: /Account/ })).toContainText(OWNER_EMAIL);
        await expect(page.getByRole('button', { name: 'Esci' })).toBeVisible();

        await more.click();
        await page.getByRole('link', { name: 'Conflitti', exact: true }).click();
        await expect(page.getByRole('heading', { name: 'Conflitti', level: 1 })).toBeVisible();
        await expect(more).toHaveAttribute('aria-current', 'page');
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

        // Vendute solo confermate e OTA; richieste da approvare e in attesa di pagamento "in attesa", a parte.
        const day = demoToday();
        const end = new Date(`${day}T00:00:00Z`);
        end.setUTCDate(end.getUTCDate() + 14);
        const period = `from=${day}&to=${end.toISOString().slice(0, 10)}`;
        const nightIndexes = (r: StaySummary) =>
            Array.from({ length: 14 }, (_, i) => i).filter((i) => {
                const night = new Date(`${day}T00:00:00Z`);
                night.setUTCDate(night.getUTCDate() + i);
                const iso = night.toISOString().slice(0, 10);

                return iso >= r.check_in && iso < r.check_out;
            });
        const cells = (r: StaySummary) => grid.getByRole('row').filter({ has: page.getByRole('rowheader', { name: r.unit.name, exact: true }) }).locator('td');

        const waiting = await apiList(page, `/reservations?status[]=AWAITING_APPROVAL&status[]=AWAITING_PAYMENT&${period}`);
        for (const r of waiting) {
            for (const i of nightIndexes(r)) {
                // Se la stessa notte ha anche un evento OTA (conflitto) la notte è venduta dall'OTA.
                await expect(cells(r).nth(i)).toHaveAttribute('data-night', /^(pending|ota)$/);
            }
        }
        for (const r of await apiList(page, `/reservations?status[]=CONFIRMED&${period}`)) {
            for (const i of nightIndexes(r)) {
                await expect(cells(r).nth(i)).toHaveAttribute('data-night', /^(direct|block)$/);
            }
        }

        const count = (kind: string) => grid.locator(`td[data-night="${kind}"]`).count();
        const sold = (await count('direct')) + (await count('ota'));
        const pending = await count('pending');
        const available = (await grid.locator('td[data-night]').count()) - (await count('block'));
        await expect(page.getByTestId('kpi-occupancy')).toContainText(`${available === 0 ? 0 : Math.round((sold / available) * 100)}%`);
        await expect(page.getByTestId('kpi-occupancy')).toContainText(`${sold} notti vendute su ${available} · ${pending} in attesa`);
        await expect(page.getByText(/^Occupazione dei prossimi 14 giorni:/)).toContainText(`${pending} in attesa, non contate`);
        await snap(page, 'm9-oggi');

        if (actions + openConflicts > 0) {
            await page.getByTestId('today-todo').first().getByRole('link').click();
            await expect(page.getByRole('heading', { level: 1 })).not.toHaveText('Oggi');
        }
    });

    test('9.3: prenotazioni con schede per stato, ricerca e dettaglio laterale', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await signIn(page);
        await page.goto('/app/prenotazioni');
        await expect(page.getByRole('heading', { name: 'Prenotazioni', level: 1 })).toBeVisible();
        const tabs = page.getByTestId('reservation-tabs');
        const table = page.getByTestId('reservations-table');
        await expect(table.getByTestId('reservation-card').first()).toBeVisible();
        await expect(page.getByTestId('reservation-tab-all')).toHaveAttribute('aria-pressed', 'true');

        // Contatore della scheda "Confermate" uguale all'API (prima pagina, "+" se ce ne sono altre).
        const confirmed = await apiCount(page, '/reservations?status[]=CONFIRMED');
        await expect(tabs.getByTestId('reservation-tab-confirmed')).toContainText(String(confirmed));
        await tabs.getByTestId('reservation-tab-confirmed').click();
        await expect(page).toHaveURL(/status=CONFIRMED/);
        await expect(page.getByTestId('reservation-tab-confirmed')).toHaveAttribute('aria-pressed', 'true');
        await expect(table.getByTestId('reservation-card').first()).toBeVisible();
        expect(await table.getByTestId('reservation-card').count()).toBe(Math.min(confirmed, 50));
        for (const row of await table.getByTestId('reservation-card').all()) {
            await expect(row).toContainText('Confermata');
        }

        // Dettaglio laterale: si apre sulla prima riga e segue la selezione.
        const preview = page.getByTestId('reservation-preview');
        await expect(preview).toBeVisible();
        const second = table.getByTestId('reservation-card').nth(1);
        if ((await table.getByTestId('reservation-card').count()) > 1) {
            const code = (await second.getByRole('link').first().textContent())?.trim() ?? '';
            await second.getByTestId('reservation-select').click();
            await expect(page).toHaveURL(/sel=/);
            await expect(preview).toContainText(code);
            await expect(second.getByTestId('reservation-select')).toHaveAttribute('aria-pressed', 'true');
        }
        await snap(page, 'm9-prenotazioni');

        // Ricerca per codice esatto dalla scheda "Tutte".
        const code = (await preview.locator('p.font-mono').textContent())?.trim() ?? '';
        await page.getByTestId('reservation-tab-all').click();
        await page.getByLabel('Codice prenotazione').fill(code);
        await page.getByRole('button', { name: 'Filtra' }).click();
        await expect(table.getByTestId('reservation-card')).toHaveCount(1);
        await page.getByTestId('reservation-open').click();
        await expect(page.getByTestId('reservation-code')).toHaveText(code);
    });

    test('9.4: calendari OTA con una scheda per OTA e procedura guidata in tre passi', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await signIn(page);
        await page.goto('/app/calendari');
        await expect(page.getByRole('heading', { name: 'Calendari OTA', level: 1 })).toBeVisible();

        // Trilocale Giardino (seed): Booking.com e Airbnb collegate nei due versi, calendari dimostrativi.
        await page.getByLabel('Unità').selectOption({ label: 'Trilocale Giardino' });
        const cards = page.getByTestId('ota-card');
        await expect(cards).toHaveCount(2);
        for (const source of ['BOOKING', 'AIRBNB']) {
            const card = page.locator(`[data-testid="ota-card"][data-source="${source}"]`);
            await expect(card.getByTestId('external-calendar-row')).toHaveCount(1);
            await expect(card.getByTestId('feed-row')).toHaveCount(1);
            await expect(card.getByRole('heading', { level: 3, name: /^Riceviamo le prenotazioni di/ })).toBeVisible();
            await expect(card.getByRole('heading', { level: 3, name: /riceve le nostre$/ })).toBeVisible();
        }
        await expect(page.getByRole('heading', { name: 'Checklist di collegamento' })).toBeVisible();
        await snap(page, 'm9-calendari');

        // Bilocale Vista Mare: procedura guidata per "Altro canale" (passo 2 saltato, nessun indirizzo esterno nei test).
        await page.getByLabel('Unità').selectOption({ label: 'Bilocale Vista Mare' });
        await expect(page.locator('[data-testid="ota-card"][data-source="OTHER"]')).toHaveCount(0);
        await page.getByTestId('ota-connect').click();
        const wizard = page.getByTestId('ota-wizard');
        await expect(wizard.locator('[aria-current="step"]')).toContainText("Scegli l'OTA");
        await wizard.getByLabel('Altro canale').check();
        await snap(page, 'm9-calendari-procedura');
        await wizard.getByRole('button', { name: 'Avanti' }).click();
        await expect(wizard.locator('[aria-current="step"]')).toContainText('Incolla il loro indirizzo');
        await expect(wizard.getByLabel('Indirizzo del calendario (iCal)')).toBeVisible();
        await wizard.getByRole('button', { name: 'Salta questo passo' }).click();
        await expect(wizard.locator('[aria-current="step"]')).toContainText('Copia il nostro');
        await wizard.getByRole('button', { name: 'Crea il calendario per Altro canale' }).click();
        await expect(wizard.getByTestId('ota-wizard-feed')).toHaveText(/^https?:\/\/.+\.ics$/);
        await wizard.getByRole('button', { name: 'Fine' }).click();
        await expect(wizard).toBeHidden();

        const other = page.locator('[data-testid="ota-card"][data-source="OTHER"]');
        await expect(other).toHaveAttribute('data-state', 'half');
        await expect(other.getByTestId('feed-row')).toHaveCount(1);
        await expect(other.getByRole('button', { name: 'Incolla il loro indirizzo' })).toBeVisible();
    });

    // 12.2 (ADR-0024): la barra in basso sostituisce il menu a scomparsa di 9.1.
    test('12.2: da telefono barra in basso con quattro voci e sezioni secondarie in "Altro"', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await signIn(page);
        const tabs = page.getByTestId('tab-bar');
        const more = tabs.getByRole('link', { name: 'Altro', exact: true });

        await page.goto('/app/calendario');
        await expect(tabs).toBeVisible();
        await expect(tabs).toHaveAccessibleName('Menu principale');
        await expect(tabs.getByRole('link')).toHaveText(['Oggi', 'Calendario', /Prenotazioni$/, /Altro$/]);
        await expect(tabs.getByRole('link', { name: 'Calendario', exact: true })).toHaveAttribute('aria-current', 'page');
        await expect(page.getByRole('button', { name: 'Menu' })).toHaveCount(0);
        await snap(page, 'm12-barra-telefono');

        await more.click();
        await expect(page.getByRole('heading', { name: 'Altro', level: 1 })).toBeVisible();
        await expect(page.getByTestId('more-properties')).toBeVisible();
        await expect(page.getByTestId('more-session').getByRole('button', { name: 'Esci' })).toBeVisible();
        await snap(page, 'm12-altro-telefono');

        // Le sezioni secondarie accendono "Altro".
        await page.getByRole('link', { name: 'Preventivi' }).click();
        await expect(page.getByRole('heading', { name: 'Preventivi', level: 1 })).toBeVisible();
        await expect(more).toHaveAttribute('aria-current', 'page');

        await more.click();
        await page.getByTestId('more-properties').getByRole('link', { name: 'Strutture' }).click();
        await expect(page.getByRole('heading', { name: 'Strutture', level: 1 })).toBeVisible();
        await expect(more).toHaveAttribute('aria-current', 'page');
    });

    test('12.2: pagina "Altro" da computer con un riquadro per sezione e lo stato', async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await signIn(page);
        await page.getByRole('navigation', { name: 'Menu principale' }).getByRole('link', { name: 'Altro', exact: true }).click();
        await expect(page.getByRole('heading', { name: 'Altro', level: 1 })).toBeVisible();
        await page.waitForLoadState('networkidle');

        for (const key of ['payments', 'quotes', 'calendars', 'direct', 'metrics', 'conflicts', 'guests', 'support', 'account']) {
            await expect(page.getByTestId(`more-${key}`)).toBeVisible();
        }

        // Strutture è nel menu laterale: in "Altro" solo sul telefono.
        await expect(page.getByTestId('more-properties')).toBeHidden();
        const openConflicts = await apiCount(page, '/conflicts?status[]=OPEN&status[]=INVESTIGATING');
        await expect(page.getByTestId('more-conflicts')).toContainText(openConflicts > 0 ? `${openConflicts} da risolvere` : 'Nessuno');
        await expect(page.getByTestId('more-account')).toContainText('Protetto');
        await snap(page, 'm12-altro');

        await page.getByTestId('more-payments').getByRole('link', { name: 'Pagamenti' }).click();
        await expect(page.getByRole('heading', { name: 'Pagamenti', level: 1 })).toBeVisible();
    });
});
