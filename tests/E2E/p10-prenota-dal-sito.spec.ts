import { createServer, type Server } from 'node:http';

import { expect, type Page, test } from '@playwright/test';

import { pickDay } from './support/calendar';
import { inDays } from './support/dates';
import { snap } from './support/screenshots';
import { secondsLeftInStep, totp } from './support/totp';
import { restoreSharedState } from './support/state';

// Segreto MFA e password del demo anche in un worker riavviato dopo un fallimento (support/state.ts).
restoreSharedState();

/*
 * M10 "Fai prenotare dal tuo sito" (ADR-0022), con i dati del seeder demo:
 * - 10.1 pagina "Prenotazioni dirette": link per lingua e provenienza con "Copia"; l'ospite che arriva
 *   da ?da=instagram&lang=en prenota in inglese e il pannello mostra la provenienza;
 * - 10.2 pulsante "Prenota" in HTML puro, incollato in un sito di prova su un'altra origine;
 * - 10.3 calendario incorporato nel sito di prova: altezza adattata dallo script, prenotazione
 *   completata con il pagamento simulato aperto fuori dall'iframe e ritorno alla conferma.
 * - ADR-0029: il soggiorno scelto sul sito del gestore (date e ospiti nel link dell'alloggio) arriva già
 *   selezionato, o viene tolto con un avviso se non è più prenotabile.
 * axe gira su ogni screenshot (support/screenshots.ts), computer (1440) e telefono (390).
 * Gira dopo m2-panel nello stesso processo (MFA del proprietario demo) e prima di pre-pilot-flows, che
 * chiude il tenant demo e deve restare l'ultimo: da qui il nome p10-… (ordine alfabetico dei file;
 * m10-… girerebbe prima di m2-panel).
 */

const OWNER_EMAIL = 'proprietario.demo@example.test';
const GUEST_PAGE = '/p/demo-alghero/casa-demo-alghero';
/**
 * Sito di prova del gestore su un'altra origine (altra porta): un vero server HTTP locale avviato dallo
 * spec, che serve il codice copiato dal pannello. Non page.route: Chrome tratta le risposte intercettate
 * come pagine pubbliche e blocca (Local Network Access) iframe e script verso il server E2E su 127.0.0.1.
 * In http come il server E2E, altrimenti l'iframe http in una pagina https sarebbe bloccato.
 */
const TEST_SITE_PORT = 8002;
const TEST_SITE = `http://127.0.0.1:${TEST_SITE_PORT}`;
let testSiteBody = '';
let testSite: Server | undefined;

function testSitePage(body: string): string {
    return `<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Sito di prova</title></head><body style="margin:0;font-family:Georgia,serif"><main style="max-width:960px;margin:0 auto;padding:24px"><h1>B&amp;B di prova</h1><p>Il nostro sito, fatto con un costruttore di siti qualsiasi.</p>${body}</main></body></html>`;
}

test.describe.configure({ mode: 'serial' });

test.beforeAll(async () => {
    testSite = createServer((_request, response) => {
        response.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
        response.end(testSitePage(testSiteBody));
    });
    await new Promise<void>((resolve) => testSite?.listen(TEST_SITE_PORT, '127.0.0.1', resolve));
});

test.afterAll(async () => {
    await new Promise<void>((resolve) => (testSite ? testSite.close(() => resolve()) : resolve()));
});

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
    test.skip(() => process.env.E2E_DEMO_MFA_SECRET === undefined, 'Serve la MFA configurata dallo spec di M2.');

    test('10.1–10.2: pagina Prenotazioni dirette su computer e telefono', async ({ browser }) => {
        const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, permissions: ['clipboard-read', 'clipboard-write'] });
        const page = await context.newPage();
        await signIn(page);

        await test.step('menu → Prenotazioni dirette: si apre la struttura', async () => {
            // 12.2: le prenotazioni dirette sono sotto "Altro".
            await page.getByRole('navigation', { name: 'Menu principale' }).getByRole('link', { name: 'Altro', exact: true }).click();
            await page.getByRole('link', { name: 'Prenotazioni dirette' }).click();
            await expect(page).toHaveURL(/\/app\/prenotazioni-dirette\/[0-9a-f-]{36}$/);
            await expect(page.getByRole('heading', { name: 'Prenotazioni dirette', level: 1 })).toBeVisible();
            await expect(page.getByTestId('direct-booking')).toHaveAttribute('data-published', '1');

            // Raggiungibile anche dalla scheda della struttura.
            const directUrl = page.url();
            await page.goto(directUrl.replace('/prenotazioni-dirette/', '/strutture/'));
            await page.getByTestId('property-direct-booking').click();
            await expect(page).toHaveURL(directUrl);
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

        await test.step('10.5: QR in anteprima, download di PNG, SVG e cartoncino PDF', async () => {
            const qr = page.getByTestId('direct-qr');
            await expect(qr.getByTestId('direct-qr-preview')).toBeVisible();
            await expect(qr.getByTestId('direct-qr-link').locator('input')).toHaveValue(/\?lang=it&da=qr$/);

            for (const [testId, name] of [
                ['direct-qr-card', /^cartoncino-prenota-casa-demo-alghero-it\.pdf$/],
                ['direct-qr-png', /^qr-prenota-casa-demo-alghero-it\.png$/],
                ['direct-qr-svg', /^qr-prenota-casa-demo-alghero-it\.svg$/],
            ] as const) {
                const [download] = await Promise.all([page.waitForEvent('download'), qr.getByTestId(testId).click()]);
                expect(download.suggestedFilename()).toMatch(name);
                // Copia per il rapporto di fine milestone (storage/ non è committata).
                await download.saveAs(`storage/m10/${download.suggestedFilename()}`);
            }

            await qr.getByLabel('Inglese').check();
            const [english] = await Promise.all([page.waitForEvent('download'), qr.getByTestId('direct-qr-card').click()]);
            expect(english.suggestedFilename()).toBe('card-book-casa-demo-alghero-en.pdf');
            await english.saveAs(`storage/m10/${english.suggestedFilename()}`);
        });

        await test.step('10.4: istruzioni per destinazione, messaggi pronti e avvisi', async () => {
            const guide = page.getByTestId('direct-guide');
            await expect(guide.getByTestId('direct-guide-ota-warning')).toContainText('Booking.com e Airbnb');

            await guide.getByTestId('direct-guide-wordpress').locator('summary').click();
            await expect(guide.getByTestId('direct-guide-wordpress')).toContainText('HTML personalizzato');
            await expect(guide.getByTestId('direct-guide-wordpress-link').locator('input')).toHaveValue(/\?lang=it&da=sito$/);

            await guide.getByTestId('direct-guide-google').locator('summary').click();
            await expect(guide.getByTestId('direct-guide-google-link').locator('input')).toHaveValue(/\?lang=it&da=google$/);
            await expect(guide.getByRole('link', { name: 'Apri la guida di Google' })).toHaveAttribute('href', 'https://support.google.com/business/answer/6218037?hl=it');
            await expect(guide.getByTestId('direct-guide-google-uncertain')).toContainText('Sito web');

            await guide.getByLabel('Inglese').check();
            await guide.getByTestId('direct-guide-whatsapp').locator('summary').click();
            await expect(guide.getByTestId('direct-guide-whatsapp-message').locator('textarea')).toHaveValue(/^Hi! .*\?lang=en&da=whatsapp$/);
            await guide.getByTestId('direct-guide-email').locator('summary').click();
            await expect(guide.getByTestId('direct-guide-email-signature').locator('input')).toHaveValue(/^Book direct at the best price: .*\?lang=en&da=email$/);
            await snap(page, 'm10-istruzioni');
        });

        await test.step('telefono: niente scorrimento orizzontale', async () => {
            await page.setViewportSize({ width: 390, height: 844 });
            await page.reload();
            await expect(page.getByTestId('direct-booking')).toBeVisible();
            // L'anteprima del QR arriva dopo la pagina: lo screenshot la aspetta.
            await expect(page.getByTestId('direct-qr-preview')).toBeVisible();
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
        // Le metriche contano le prenotazioni per data di arrivo e partono dal mese corrente: il periodo
        // deve comprendere l'arrivo al giorno 100, altrimenti a fine mese la tabella resta vuota.
        await page.locator('input[name="from"]').fill(inDays(0));
        await page.locator('input[name="to"]').fill(inDays(120));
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
        testSiteBody = buttonCode;
        await visitor.goto(`${TEST_SITE}/`);
        await snap(visitor, 'm10-pulsante-sito-di-prova');
        await visitor.getByRole('link', { name: 'Prenota ora' }).click();
        await expect(visitor).toHaveURL(new RegExp(`127\\.0\\.0\\.1:\\d+${GUEST_PAGE}\\?lang=it&da=sito$`));
        await expect(visitor.getByRole('heading', { name: 'Casa Demo Alghero', level: 1 })).toBeVisible();
        await visitorContext.close();
    });

    test("10.3: calendario incorporato in un sito di prova su un'altra origine, prenotazione fino alla conferma", async ({ browser }) => {
        const owner = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        await signIn(owner);
        await owner.goto('/app/prenotazioni-dirette');
        const calendarCode = await owner.getByTestId('direct-calendar-code').locator('textarea').inputValue();
        await owner.close();
        expect(calendarCode).toMatch(
            /^<iframe src="http:\/\/127\.0\.0\.1:\d+\/e\/demo-alghero\/casa-demo-alghero\?lang=it&amp;da=sito" title="Prenota Casa Demo Alghero" data-booking-engine [^>]*><\/iframe>\n<script src="http:\/\/127\.0\.0\.1:\d+\/embed\.js" async><\/script>$/,
        );

        const visitorContext = await browser.newContext({ viewport: { width: 1280, height: 900 } });
        const visitor = await visitorContext.newPage();
        testSiteBody = calendarCode;
        await visitor.goto(`${TEST_SITE}/prenota`);

        const iframe = visitor.locator('iframe[data-booking-engine]');
        const frame = visitor.frameLocator('iframe[data-booking-engine]');

        await test.step("il calendario si carica nel sito e lo script ne adatta l'altezza", async () => {
            await expect(frame.getByRole('heading', { name: 'Casa Demo Alghero', level: 1 })).toBeVisible();
            // Altezza impostata da /embed.js con il messaggio della vista: uguale al contenuto, senza barra interna.
            await expect.poll(async () => iframe.evaluate((el: HTMLIFrameElement) => el.style.height)).toMatch(/^\d+px$/);
            const [frameHeight, contentHeight] = await Promise.all([
                iframe.evaluate((el: HTMLIFrameElement) => el.getBoundingClientRect().height),
                frame.locator('body').evaluate((body) => Math.ceil(body.getBoundingClientRect().height)),
            ]);
            expect(Math.abs(frameHeight - Math.max(contentHeight, 640))).toBeLessThanOrEqual(2);
            await snap(visitor, 'm10-calendario-sito-di-prova');
        });

        await test.step("scelta delle date e dati dell'ospite dentro l'iframe", async () => {
            await frame.getByTestId('unit-card').filter({ hasText: 'Bilocale Vista Mare' }).getByRole('link', { name: 'Scegli le date' }).click();
            await pickDay(frame, inDays(110));
            await pickDay(frame, inDays(115));
            await expect(frame.getByTestId('price-total')).toHaveText(/€/);
            await frame.getByLabel('Nome', { exact: true }).fill('Chiara');
            await frame.getByLabel('Cognome', { exact: true }).fill('Incorporata');
            await frame.getByLabel('Email', { exact: true }).fill('chiara.calendario@example.test');
            await frame.getByLabel('Telefono', { exact: true }).fill('+39 333 000 0199');
            await frame.locator('select[name="country_code"]').selectOption('IT');
            await frame.locator('input[name="accept_terms"]').check();
            await frame.locator('input[name="accept_privacy"]').check();
        });

        await test.step("il pagamento si apre fuori dall'iframe e il ritorno va alla conferma", async () => {
            await frame.getByRole('button', { name: 'Prosegui al pagamento' }).click();
            // Il browser può consentire la navigazione della finestra principale o lasciarla al link
            // "Apri la pagina di pagamento" (target="_top"): in entrambi i casi il pagamento è a pagina intera.
            const checkout = visitor.getByRole('heading', { name: 'Pagamento simulato' });
            const openPayment = frame.getByTestId('open-payment');
            const outcome = await Promise.race([
                checkout.waitFor({ timeout: 15_000 }).then(() => 'checkout', () => null),
                openPayment.waitFor({ timeout: 15_000 }).then(() => 'link', () => null),
            ]);
            if (outcome === 'link') {
                await openPayment.click();
            }
            await expect(checkout).toBeVisible();
            expect(new URL(visitor.url()).origin).not.toBe(TEST_SITE);
            await expect(visitor.locator('iframe[data-booking-engine]')).toHaveCount(0);

            await visitor.getByRole('button', { name: 'Pagamento riuscito' }).click();
            await expect(visitor).toHaveURL(new RegExp(`${GUEST_PAGE}/prenotazione/[A-Z0-9]{8}\\?session=`));
            await expect(visitor.getByTestId('reservation-status')).toHaveAttribute('data-status', 'CONFIRMED', { timeout: 15_000 });
            await snap(visitor, 'm10-calendario-conferma');
        });

        await visitorContext.close();
    });
    test("ADR-0029: il soggiorno scelto sul sito del gestore arriva nella pagina dell'alloggio", async ({ browser }) => {
        const context = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'it-IT', isMobile: true, hasTouch: true });
        const page = await context.newPage();
        await page.goto(GUEST_PAGE);
        const unitPage = await page.getByTestId('unit-card').filter({ hasText: 'Bilocale Vista Mare' }).getByRole('link', { name: 'Scegli le date' }).getAttribute('href');
        expect(unitPage).toMatch(new RegExp(`^${GUEST_PAGE}/alloggi/[0-9a-f-]+$`));

        await test.step('date libere: già scelte, con gli ospiti del link e il prezzo calcolato dall\'API', async () => {
            // Giorni 120–125 liberi nel seeder e negli altri spec; 5 notti soddisfano anche l'alta stagione.
            const quote = page.waitForRequest((request) => request.url().endsWith('/quote-price') && (request.postDataJSON() as { adults: number }).adults === 3);
            await page.goto(`${unitPage}?lang=it&da=sito&check_in=${inDays(120)}&check_out=${inDays(125)}&adults=3&children=0`);
            const sent = (await quote).postDataJSON() as { check_in: string; check_out: string; children: number };
            expect(sent).toMatchObject({ check_in: inDays(120), check_out: inDays(125), children: 0 });
            await expect(page.getByTestId('stay-summary')).toContainText('5 notti');
            await expect(page.getByTestId('price-total')).toHaveText(/€/);
            await expect(page.getByTestId('arrival-stay-notice')).toHaveCount(0);
            await snap(page, 'adr0029-soggiorno-dal-sito');
        });

        await test.step('date occupate: tolte, con l\'avviso di sceglierne altre', async () => {
            // Blocco manuale del seeder ai giorni 45–48 del Bilocale.
            await page.goto(`${unitPage}?check_in=${inDays(44)}&check_out=${inDays(47)}`);
            await expect(page.getByTestId('arrival-stay-notice')).toBeVisible();
            await expect(page.getByTestId('price-total')).toHaveCount(0);
        });

        await test.step('date nel passato o non valide: ignorate', async () => {
            await page.goto(`${unitPage}?check_in=${inDays(-3)}&check_out=${inDays(-1)}`);
            await expect(page.getByTestId('arrival-stay-notice')).toBeVisible();
            await page.goto(`${unitPage}?check_in=2027-02-30&check_out=2027-03-02`);
            await expect(page.getByTestId('calendar')).toBeVisible();
            await expect(page.getByTestId('arrival-stay-notice')).toHaveCount(0);
            await expect(page.getByTestId('price-total')).toHaveCount(0);
        });

        await context.close();
    });
});
