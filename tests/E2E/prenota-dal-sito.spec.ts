import { expect, type Page, test } from '@playwright/test';

import { inDays } from './support/dates';
import { snap } from './support/screenshots';
import { secondsLeftInStep, totp } from './support/totp';

/*
 * M10 "Fai prenotare dal tuo sito" (ADR-0022), con i dati del seeder demo:
 * - 10.1 pagina "Prenotazioni dirette": link per lingua e provenienza con "Copia"; l'ospite che arriva
 *   da ?da=instagram&lang=en prenota in inglese e il pannello mostra la provenienza;
 * - 10.2 pulsante "Prenota" in HTML puro, incollato in un sito di prova su un'altra origine.
 * axe gira su ogni screenshot (support/screenshots.ts), computer (1440) e telefono (390).
 * Gira dopo m2-panel nello stesso processo (MFA del proprietario demo).
 */

const OWNER_EMAIL = 'proprietario.demo@example.test';
const GUEST_PAGE = '/p/demo-alghero/casa-demo-alghero';
/** Sito di prova del gestore su un'altra origine: le richieste si servono qui, senza rete. */
const TEST_SITE = 'https://sito-prova.example';

test.describe.configure({ mode: 'serial' });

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

async function expectNoHorizontalScroll(page: Page): Promise<void> {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow, 'scorrimento orizzontale della pagina').toBeLessThanOrEqual(0);
}

/** Sceglie un giorno del calendario ospite, passando ai mesi successivi se serve. */
async function pickDay(page: Page, day: string, nextMonthLabel: string): Promise<void> {
    const button = page.locator(`[data-day="${day}"] button`);
    for (let i = 0; i < 12 && !(await button.isVisible()); i++) {
        await page.getByRole('button', { name: nextMonthLabel }).click();
    }
    await button.click();
}

/** Prenotazione del Bilocale dalla pagina ospite in inglese, fino al pagamento simulato riuscito. */
async function bookInEnglish(page: Page, checkIn: string, checkOut: string, email: string): Promise<string> {
    await page.getByTestId('unit-card').filter({ hasText: 'Sea View' }).getByRole('link', { name: 'Choose dates' }).click();
    await pickDay(page, checkIn, 'Next month');
    await pickDay(page, checkOut, 'Next month');
    await expect(page.getByTestId('price-total')).toHaveText(/€/);
    await page.getByLabel('First name', { exact: true }).fill('Chiara');
    await page.getByLabel('Last name', { exact: true }).fill('Prova');
    await page.getByLabel('Email', { exact: true }).fill(email);
    await page.getByLabel('Phone', { exact: true }).fill('+39 333 000 0199');
    await page.locator('select[name="country_code"]').selectOption('IT');
    await page.locator('input[name="accept_terms"]').check();
    await page.locator('input[name="accept_privacy"]').check();
    await page.getByRole('button', { name: 'Continue to payment' }).click();
    // Anche la pagina del pagamento simulato segue la lingua della prenotazione.
    await expect(page.getByRole('heading', { name: 'Simulated payment' })).toBeVisible();
    await page.getByRole('button', { name: 'Payment succeeded' }).click();
    await expect(page).toHaveURL(/\/prenotazione\/[A-Z0-9]{8}\?session=/);
    await expect(page.getByTestId('reservation-status')).toHaveAttribute('data-status', 'CONFIRMED', { timeout: 15_000 });

    return /prenotazione\/([A-Z0-9]{8})/.exec(page.url())?.[1] ?? '';
}

/** Dettaglio della prenotazione nel pannello, cercata per codice con l'API della sessione. */
async function openReservation(page: Page, code: string): Promise<void> {
    const response = await page.request.get(`/api/v1/admin/reservations?q=${code}`, { headers: { Accept: 'application/json', Referer: page.url() } });
    expect(response.status()).toBe(200);
    const id = ((await response.json()) as { data: { id: string }[] }).data[0]?.id ?? '';
    expect(id).not.toBe('');
    await page.goto(`/app/prenotazioni/${id}`);
}

test.describe('M10 prenota dal tuo sito', () => {
    test.skip(() => process.env.E2E_DEMO_MFA_SECRET === undefined, 'Serve la MFA configurata dallo spec di M2 nello stesso processo.');

    test('10.1–10.2: pagina Prenotazioni dirette su computer e telefono', async ({ browser }) => {
        const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, permissions: ['clipboard-read', 'clipboard-write'] });
        const page = await context.newPage();
        await signIn(page);

        await test.step('menu → Prenotazioni dirette: si apre la struttura', async () => {
            await page.getByRole('link', { name: 'Prenotazioni dirette' }).click();
            await expect(page).toHaveURL(/\/app\/prenotazioni-dirette\/[0-9a-f-]{36}$/);
            await expect(page.getByRole('heading', { name: 'Prenotazioni dirette', level: 1 })).toBeVisible();
            await expect(page.getByTestId('direct-booking')).toHaveAttribute('data-published', '1');
        });

        await test.step('10.1: link con lingua e provenienza, "Copia" negli appunti', async () => {
            const field = page.getByTestId('direct-link-value').locator('input');
            await expect(field).toHaveValue(new RegExp(`${GUEST_PAGE}\\?lang=it&da=sito$`));

            await page.getByTestId('direct-link-source').selectOption('instagram');
            await page.getByTestId('direct-link').getByLabel('Inglese').check();
            await expect(field).toHaveValue(new RegExp(`${GUEST_PAGE}\\?lang=en&da=instagram$`));

            await page.getByTestId('direct-link-value-copy').click();
            await expect(page.getByText('Copiato negli appunti.')).toBeVisible();
            expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(await field.inputValue());

            await page.getByTestId('direct-link-source').selectOption('plain');
            await expect(field).toHaveValue(new RegExp(`${GUEST_PAGE}\\?lang=en$`));
        });

        await test.step('10.2: pulsante in HTML puro, tre colori, anteprima', async () => {
            const code = page.getByTestId('direct-button-code').locator('textarea');
            await expect(code).toHaveValue(/^<a href="[^"]+\?lang=it&amp;da=sito" rel="noopener" style="[^"]*background:#0f766e;[^"]*">Prenota ora<\/a>$/);

            await page.getByTestId('direct-button-color-dark').check();
            await expect(code).toHaveValue(/background:#111827;/);

            await page.getByTestId('direct-button-color-custom').check();
            await page.getByTestId('direct-button-custom').fill('#fde047');
            // Fondo chiaro: testo scuro in automatico per il contrasto.
            await expect(code).toHaveValue(/background:#fde047;[^"]*color:#111827;/);
            await expect(code).not.toHaveValue(/<script|class=|onclick/i);

            await page.getByTestId('direct-button-color-page').check();
            await expect(page.getByTestId('direct-button-preview').getByRole('link', { name: 'Prenota ora' })).toBeVisible();
            await snap(page, 'm10-prenotazioni-dirette-computer');
        });

        await test.step('telefono: niente scorrimento orizzontale', async () => {
            await page.setViewportSize({ width: 390, height: 844 });
            await page.reload();
            await expect(page.getByTestId('direct-booking')).toBeVisible();
            await expectNoHorizontalScroll(page);
            await snap(page, 'm10-prenotazioni-dirette-telefono');
        });

        await context.close();
    });

    test('10.1: l\'ospite arriva da Instagram in inglese e il pannello mostra la provenienza', async ({ browser }) => {
        const guest = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'it-IT', isMobile: true, hasTouch: true });
        const guestPage = await guest.newPage();
        // Lingua dal link (non dal browser italiano) e provenienza dal parametro da=.
        await guestPage.goto(`${GUEST_PAGE}?lang=en&da=instagram`);
        await expect(guestPage.getByRole('heading', { name: 'Casa Demo Alghero', level: 1 })).toBeVisible();
        await expect(guestPage.getByText('Choose dates').first()).toBeVisible();
        // 5 notti: soddisfano anche il minimo dell'alta stagione; date libere nel seeder e negli altri spec.
        const code = await bookInEnglish(guestPage, inDays(100), inDays(105), 'chiara.instagram@example.test');
        expect(await guest.cookies()).not.toContainEqual(expect.objectContaining({ value: 'instagram' }));
        await guest.close();

        const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        await signIn(page);
        await openReservation(page, code);
        await expect(page.getByTestId('reservation-source')).toHaveText('Provenienza: Instagram');

        await page.goto('/app/metriche');
        await expect(page.getByTestId('metrics-by-source')).toBeVisible();
        await page.close();
    });

    test('10.2: il pulsante incollato in un sito di prova su un\'altra origine apre la pagina di prenotazione', async ({ browser }) => {
        const owner = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        await signIn(owner);
        await owner.goto('/app/prenotazioni-dirette');
        const buttonCode = await owner.getByTestId('direct-button-code').locator('textarea').inputValue();
        await owner.close();

        const visitorContext = await browser.newContext({ viewport: { width: 1280, height: 800 } });
        const visitor = await visitorContext.newPage();
        await visitor.route(`${TEST_SITE}/**`, (route) =>
            route.fulfill({
                contentType: 'text/html; charset=utf-8',
                body: `<!doctype html><html lang="it"><head><meta charset="utf-8"><title>Sito di prova</title></head><body><main><h1>B&amp;B di prova</h1><p>Il nostro sito.</p>${buttonCode}</main></body></html>`,
            }),
        );
        await visitor.goto(`${TEST_SITE}/`);
        await snap(visitor, 'm10-pulsante-sito-di-prova');
        await visitor.getByRole('link', { name: 'Prenota ora' }).click();
        await expect(visitor).toHaveURL(new RegExp(`127\\.0\\.0\\.1:\\d+${GUEST_PAGE}\\?lang=it&da=sito$`));
        await expect(visitor.getByRole('heading', { name: 'Casa Demo Alghero', level: 1 })).toBeVisible();
        await visitorContext.close();
    });
});
