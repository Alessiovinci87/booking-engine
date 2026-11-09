import { type Browser, type BrowserContext, expect, type Page, test } from '@playwright/test';

import { runOutbox } from './support/artisan';
import { inDays } from './support/dates';
import { snap } from './support/screenshots';
import { secondsLeftInStep, totp } from './support/totp';

/*
 * Verifica pre-pilota (punto 9): flussi completi che gli spec di milestone non coprivano nella
 * combinazione telefono / desktop, con axe (WCAG 2.2 AA) su ogni pagina attraversata (snap):
 * - prenotazione immediata dal desktop (m3 la fa dal telefono), anche in inglese;
 * - richiesta inviata dal desktop e approvata dal gestore dal telefono;
 * - cancellazione con rimborso dal telefono ed email all'ospite;
 * - uscita dalla piattaforma: pagina ospite offline, feed FROZEN che serve ancora le date occupate,
 *   poi RETIRED (410) dopo la conferma del gestore.
 * Gira per ultimo (ordine alfabetico, dopo m9): l'uscita lascia il tenant demo in OFFBOARDING.
 * Serve la MFA configurata dallo spec di M2 nello stesso processo:
 *     npx playwright test m2-panel pre-pilot-flows
 * Preventivo scaduto: non riproducibile nel browser senza spostare l'orologio del server; coperto dai
 * test Feature (Quotes) e tra le prove da fare con Alessio.
 */

const TENANT = 'demo-alghero';
const PROPERTY = 'casa-demo-alghero';
const OWNER_EMAIL = 'proprietario.demo@example.test';
const GUEST_PAGE = `/p/${TENANT}/${PROPERTY}`;
const PHONE = { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true };

let instantCode = '';

async function newContext(browser: Browser, phone: boolean): Promise<BrowserContext> {
    return browser.newContext({ locale: 'it-IT', timezoneId: 'Europe/Rome', ...(phone ? PHONE : {}) });
}

async function signIn(page: Page): Promise<void> {
    await page.goto('/app');
    await page.getByLabel('Email').fill(OWNER_EMAIL);
    await page.getByLabel('Password').fill(process.env.E2E_DEMO_PASSWORD ?? '');
    await page.getByRole('button', { name: 'Accedi' }).click();
    // Codice nuovo: quello degli spec precedenti potrebbe essere già stato usato (anti-replay).
    await page.waitForTimeout(secondsLeftInStep() * 1000 + 500);
    await page.getByLabel('Codice a 6 cifre').fill(totp(process.env.E2E_DEMO_MFA_SECRET ?? ''));
    await page.getByRole('button', { name: 'Verifica' }).click();
    await expect(page.getByRole('heading', { name: 'Oggi', level: 1 })).toBeVisible();
}

async function reauthIfAsked(page: Page): Promise<void> {
    const prompt = page.getByTestId('reauth');

    // isVisible() non aspetta: si attende il riquadro fino a 5 secondi, poi si prosegue senza.
    const shown = await prompt.waitFor({ state: 'visible', timeout: 5_000 }).then(() => true, () => false);

    if (shown) {
        await prompt.getByLabel('Password').fill(process.env.E2E_DEMO_PASSWORD ?? '');
        await prompt.getByRole('button', { name: 'Conferma e continua' }).click();
    }
}

/** Dal telefono il menu è chiuso: si apre con il pulsante "Menu" (9.1). */
async function openReservationsFromMenu(page: Page, phone: boolean): Promise<void> {
    if (phone) {
        await page.getByRole('button', { name: 'Menu' }).click();
    }

    await page.getByRole('navigation', { name: 'Menu principale' }).getByRole('link', { name: 'Prenotazioni', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Prenotazioni', level: 1 })).toBeVisible();
}

async function openReservationByText(page: Page, text: string): Promise<void> {
    const row = page.getByTestId('reservations-table').locator('tbody tr').filter({ hasText: text }).first();
    await expect(row).toBeVisible();
    await row.getByRole('link').first().click();
    await expect(page.getByTestId('reservation-code')).toHaveText(/^[A-Z0-9]{8}$/);
}

async function expectStatus(page: Page, label: string): Promise<void> {
    await expect(async () => {
        await page.reload();
        await expect(page.getByTestId('reservation-status').first()).toHaveText(label, { timeout: 2_000 });
    }).toPass({ timeout: 20_000 });
}

/** Sceglie un giorno sul calendario, andando avanti di mese se non è visibile. */
async function pickDay(page: Page, day: string): Promise<void> {
    const button = page.locator(`[data-day="${day}"] button`);

    for (let i = 0; i < 12 && !(await button.isVisible()); i++) {
        await page.getByRole('button', { name: 'Mese successivo' }).click();
    }

    await button.click();
}

async function guestFillsForm(page: Page, first: string, last: string, email: string): Promise<void> {
    await page.getByLabel('Nome', { exact: true }).fill(first);
    await page.getByLabel('Cognome', { exact: true }).fill(last);
    await page.getByLabel('Email', { exact: true }).fill(email);
    await page.getByLabel('Telefono', { exact: true }).fill('+39 333 000 0177');
    await page.locator('select[name="country_code"]').selectOption('IT');
    await page.locator('input[name="accept_terms"]').check();
    await page.locator('input[name="accept_privacy"]').check();
}

test.describe.configure({ mode: 'serial' });

test.describe('Verifica pre-pilota: flussi su telefono e desktop', () => {
    test.beforeEach(() => {
        test.skip(process.env.E2E_DEMO_MFA_SECRET === undefined, 'Serve la MFA configurata dallo spec di M2 nello stesso processo.');
    });

    test('prenotazione immediata dal desktop, confermata dal pagamento simulato', async ({ browser }) => {
        const context = await newContext(browser, false);
        const page = await context.newPage();

        await page.goto(GUEST_PAGE);
        await expect(page.getByRole('heading', { name: 'Casa Demo Alghero', level: 1 })).toBeVisible();
        await snap(page, 'pp-desktop-struttura');

        await page.getByTestId('unit-card').filter({ hasText: 'Bilocale Vista Mare' }).getByRole('link', { name: 'Scegli le date' }).click();
        await pickDay(page, inDays(80));
        await pickDay(page, inDays(83));
        await expect(page.getByText('3 notti')).toBeVisible();
        await expect(page.getByTestId('price-total')).toHaveText(/€/);
        await guestFillsForm(page, 'Desk', 'Topprova', 'desk.topprova@example.test');
        await snap(page, 'pp-desktop-dati');

        await page.getByRole('button', { name: 'Prosegui al pagamento' }).click();
        await expect(page.getByRole('heading', { name: 'Pagamento simulato' })).toBeVisible();
        await snap(page, 'pp-desktop-pagamento');
        await page.getByRole('button', { name: 'Pagamento riuscito' }).click();

        await expect(page.getByTestId('reservation-status')).toHaveAttribute('data-status', 'CONFIRMED', { timeout: 15_000 });
        instantCode = /prenotazione\/([A-Z0-9]{8})/.exec(page.url())?.[1] ?? '';
        expect(instantCode).toMatch(/^[A-Z0-9]{8}$/);
        await snap(page, 'pp-desktop-confermata');

        await page.goto(GUEST_PAGE);
        await page.getByLabel('Lingua').selectOption('en');
        await expect(page.getByRole('heading', { name: 'Accommodation' })).toBeVisible();
        await snap(page, 'pp-desktop-inglese');

        await context.close();
    });

    test('richiesta dal desktop, approvata dal gestore dal telefono', async ({ browser }) => {
        const guestContext = await newContext(browser, false);
        const guest = await guestContext.newPage();
        await guest.goto(GUEST_PAGE);
        await guest.getByTestId('unit-card').filter({ hasText: 'Trilocale Giardino' }).getByRole('link', { name: 'Scegli le date' }).click();
        await pickDay(guest, inDays(90));
        await pickDay(guest, inDays(93));
        await expect(guest.getByTestId('price-total')).toHaveText(/€/);
        await guestFillsForm(guest, 'Tele', 'Approvazione', 'tele.approvazione@example.test');
        await guest.getByRole('button', { name: 'Invia la richiesta e autorizza il pagamento' }).click();
        await expect(guest.getByRole('heading', { name: 'Pagamento simulato' })).toBeVisible();
        await guest.getByRole('button', { name: 'Pagamento riuscito' }).click();
        await expect(guest.getByTestId('reservation-status')).toHaveAttribute('data-status', 'AWAITING_APPROVAL', { timeout: 15_000 });
        await snap(guest, 'pp-desktop-richiesta-inviata');
        await guestContext.close();

        const managerContext = await newContext(browser, true);
        const manager = await managerContext.newPage();
        await signIn(manager);
        await snap(manager, 'pp-telefono-oggi');
        await openReservationsFromMenu(manager, true);
        await snap(manager, 'pp-telefono-prenotazioni');
        await openReservationByText(manager, 'Approvazione');
        await expect(manager.getByTestId('reservation-status').first()).toHaveText('Da approvare');
        await snap(manager, 'pp-telefono-richiesta');

        await manager.getByTestId('action-approve').click();
        await manager.getByTestId('action-form').getByRole('button', { name: 'Conferma' }).click();
        await expectStatus(manager, 'Confermata');
        await snap(manager, 'pp-telefono-approvata');

        await managerContext.close();
    });

    test('cancellazione con rimborso dal telefono, email all\'ospite', async ({ browser }) => {
        test.skip(instantCode === '', 'Serve la prenotazione immediata del primo test.');
        const context = await newContext(browser, true);
        const page = await context.newPage();
        await signIn(page);
        await openReservationsFromMenu(page, true);
        await openReservationByText(page, 'Topprova');

        await page.getByTestId('action-cancel').click();
        await snap(page, 'pp-telefono-cancellazione');
        await page.getByTestId('action-form').getByRole('button', { name: 'Cancella la prenotazione' }).click();
        await reauthIfAsked(page);
        await expect(page.getByTestId('reservation-status').first()).toHaveText('Cancellata', { timeout: 15_000 });
        await snap(page, 'pp-telefono-cancellata');

        runOutbox();
        await page.goto('/dev/mail');
        const item = page.getByTestId('dev-mail-item').filter({ hasText: 'desk.topprova@example.test' }).filter({ hasText: 'reservation.cancelled' });
        await expect(item.first()).toBeVisible();

        await context.close();
    });

    test('uscita: pagina ospite offline, feed FROZEN con le date occupate, poi RETIRED (410)', async ({ browser }) => {
        const context = await newContext(browser, false);
        const page = await context.newPage();
        await signIn(page);

        // URL dei feed del Trilocale, letti prima dell'uscita dalla pagina dei calendari.
        await page.goto('/app/calendari');
        await page.getByLabel('Unità').selectOption({ label: 'Trilocale Giardino' });
        await expect(page.getByTestId('feed-row')).toHaveCount(2);
        const feedPath = async (destination: string) => new URL(((await page.locator(`[data-testid="feed-row"][data-destination="${destination}"]`).first().locator('p.break-all').textContent()) ?? '').trim()).pathname;
        const airbnbFeed = await feedPath('AIRBNB');
        const bookingFeed = await feedPath('BOOKING');
        const before = await (await page.request.get(airbnbFeed)).text();
        expect(before).toContain('BEGIN:VEVENT');

        await page.goto('/app/uscita');
        await expect(page.getByTestId('offboarding-status')).toContainText('Account attivo');
        await snap(page, 'pp-uscita-attivo');
        await page.getByTestId('offboarding-start').click();
        await page.getByTestId('offboarding-start-confirm').click();
        await reauthIfAsked(page);
        await expect(page.getByTestId('offboarding-status')).toContainText('Uscita in corso', { timeout: 15_000 });
        await snap(page, 'pp-uscita-in-corso');

        await test.step('pagina ospite e API pubblica non accettano più prenotazioni', async () => {
            const property = await page.request.get(`/api/v1/public/${TENANT}/${PROPERTY}?locale=it`);
            expect(property.status()).not.toBe(200);
        });

        await test.step('feed FROZEN: stesse date occupate, mai un calendario vuoto (regola 16)', async () => {
            const frozen = await page.request.get(airbnbFeed);
            expect(frozen.status()).toBe(200);
            const body = await frozen.text();
            expect(body).toContain('BEGIN:VEVENT');
            const uids = (text: string) => [...text.matchAll(/^UID:(.+)$/gm)].map((m) => m[1]?.trim()).sort();
            expect(uids(body)).toEqual(uids(before));
            await expect(page.getByTestId('offboarding-feeds')).toContainText('Congelato');
        });

        await test.step('il gestore conferma di aver tolto il feed per Booking.com → RETIRED, 410', async () => {
            const row = page.getByTestId('offboarding-feeds').locator('tbody tr').filter({ hasText: 'Trilocale Giardino' }).filter({ hasText: 'Booking' }).first();
            await row.getByTestId('feed-confirm-removed').click();
            await row.getByTestId('feed-confirm-removed-yes').click();
            await reauthIfAsked(page);
            await expect(row).toContainText('Disattivato', { timeout: 15_000 });
            await snap(page, 'pp-uscita-feed-disattivato');

            expect((await page.request.get(bookingFeed)).status()).toBe(410);
            // L'altro feed resta FROZEN e continua a servire le date.
            expect(await (await page.request.get(airbnbFeed)).text()).toContain('BEGIN:VEVENT');
        });

        await context.close();

        const phone = await newContext(browser, true);
        const phonePage = await phone.newPage();
        await signIn(phonePage);
        await phonePage.goto('/app/uscita');
        await expect(phonePage.getByTestId('offboarding-page')).toBeVisible();
        await snap(phonePage, 'pp-telefono-uscita');
        // Conflitti dal telefono: la pagina resta consultabile in sola lettura durante l'uscita.
        await phonePage.goto('/app/conflitti');
        await expect(phonePage.getByRole('heading', { name: 'Conflitti di calendario', level: 1 })).toBeVisible();
        await snap(phonePage, 'pp-telefono-conflitti');
        await phone.close();
    });
});
