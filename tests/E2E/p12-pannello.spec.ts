import { expect, type Page, test } from '@playwright/test';

import { pickDay } from './support/calendar';
import { inDays } from './support/dates';
import { snap } from './support/screenshots';
import { restoreSharedState } from './support/state';
import { secondsLeftInStep, totp } from './support/totp';

// Segreto MFA e password del demo anche in un worker riavviato dopo un fallimento (support/state.ts).
restoreSharedState();

/*
 * M12 "Restyling a card" (ADR-0024), pannello del gestore (12.3–12.7): azioni nelle card di "Oggi",
 * calendario su computer e telefono, filtri delle prenotazioni, dettaglio, strutture e pagine restanti.
 * Ogni snap() controlla anche axe (zero violazioni serie o critiche). Dopo gli spec di M2 (MFA) e di M11.
 */

const OWNER_EMAIL = 'proprietario.demo@example.test';
const GUEST_PAGE = '/p/demo-alghero/casa-demo-alghero';
const PHONE = { width: 390, height: 844 };
const DESKTOP = { width: 1440, height: 900 };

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

/** Richiesta dell'ospite sul Trilocale (su richiesta) con autorizzazione simulata: resta da approvare. */
async function guestRequest(page: Page, firstName: string, lastName: string, from: number): Promise<void> {
    await page.goto(GUEST_PAGE);
    await page.getByTestId('unit-card').filter({ hasText: 'Trilocale Giardino' }).getByRole('link', { name: 'Scegli le date' }).click();
    await pickDay(page, inDays(from));
    await pickDay(page, inDays(from + 2));
    await expect(page.getByTestId('price-total')).toHaveText(/€/);
    await page.getByLabel('Nome', { exact: true }).fill(firstName);
    await page.getByLabel('Cognome', { exact: true }).fill(lastName);
    await page.getByLabel('Email', { exact: true }).fill(`${firstName.toLowerCase()}.${lastName.toLowerCase()}@example.test`);
    await page.getByLabel('Telefono', { exact: true }).fill('+39 333 000 0312');
    await page.locator('select[name="country_code"]').selectOption('IT');
    await page.locator('input[name="accept_terms"]').check();
    await page.locator('input[name="accept_privacy"]').check();
    await page.getByRole('button', { name: 'Invia la richiesta e autorizza il pagamento' }).click();
    await expect(page.getByRole('heading', { name: 'Pagamento simulato' })).toBeVisible();
    await page.getByRole('button', { name: 'Pagamento riuscito' }).click();
    await expect(page.getByTestId('reservation-status')).toHaveAttribute('data-status', 'AWAITING_APPROVAL', { timeout: 15_000 });
}

/** Nessuno scorrimento orizzontale della pagina (12.1): in caso contrario elenca gli elementi che sbordano. */
async function expectNoHorizontalScroll(page: Page): Promise<void> {
    const overflow = await page.evaluate(() => {
        const width = document.documentElement.clientWidth;
        const offenders = [...document.querySelectorAll<HTMLElement>('body *')]
            .filter((el) => el.getBoundingClientRect().right > width + 1 && el.getClientRects().length > 0)
            .filter((el) => getComputedStyle(el).position !== 'fixed')
            .slice(0, 8)
            .map((el) => `${el.tagName.toLowerCase()}.${String(el.className).slice(0, 80)} → ${Math.round(el.getBoundingClientRect().right)}`);

        return { scroll: document.documentElement.scrollWidth, width, offenders };
    });
    expect(overflow.scroll, overflow.offenders.join('\n')).toBeLessThanOrEqual(overflow.width);
}

test.describe('M12 pannello a card', () => {
    test.skip(() => process.env.E2E_DEMO_MFA_SECRET === undefined, 'Serve la MFA configurata dallo spec di M2.');

    test('12.3: "Oggi" a card, con Approva e Rifiuta nella card della richiesta', async ({ browser }) => {
        const guestContext = await browser.newContext({ locale: 'it-IT', timezoneId: 'Europe/Rome' });
        await guestRequest(await guestContext.newPage(), 'Nadia', 'Cardtest', 120);
        await guestContext.close();

        const context = await browser.newContext({ locale: 'it-IT', timezoneId: 'Europe/Rome', viewport: DESKTOP });
        const page = await context.newPage();
        await signIn(page);
        await expect(page.getByRole('heading', { name: 'Oggi', level: 1 })).toBeVisible();
        await page.waitForLoadState('networkidle');

        for (const kpi of ['kpi-arrivals', 'kpi-departures', 'kpi-todo', 'kpi-occupancy', 'kpi-revenue']) {
            await expect(page.getByTestId(kpi)).toBeVisible();
        }
        await expect(page.getByTestId('kpi-occupancy').getByRole('progressbar')).toHaveAttribute('aria-valuenow', /^\d+$/);
        await expect(page.getByTestId('today-property').first()).toBeVisible();

        const card = page.getByTestId('today-todo').filter({ hasText: 'Nadia Cardtest' });
        await expect(card).toBeVisible();
        await expect(card.getByText('Da approvare')).toBeVisible();

        // "Approva" apre la stessa conferma del dettaglio, con l'avviso sulle OTA; "Annulla" non cambia nulla.
        await card.getByTestId('today-approve').click();
        await expect(card.getByTestId('today-action-form')).toContainText('Prima di approvare controlla Booking.com e Airbnb');
        await snap(page, 'm12-oggi-approva');
        await card.getByRole('button', { name: 'Annulla' }).click();
        await expect(card.getByTestId('today-action-form')).toHaveCount(0);

        // "Rifiuta" con il motivo facoltativo, dallo stesso endpoint del dettaglio.
        await card.getByTestId('today-reject').click();
        await card.getByLabel('Motivo (facoltativo, solo per il pannello)').fill('Date non disponibili (test M12)');
        await card.getByTestId('today-action-form').getByRole('button', { name: 'Rifiuta' }).click();
        await expect(page.getByTestId('toasts')).toContainText('Richiesta rifiutata');
        await expect(page.getByTestId('today-todo').filter({ hasText: 'Nadia Cardtest' })).toHaveCount(0);
        await snap(page, 'm12-oggi');

        // La prenotazione è davvero rifiutata.
        await page.goto('/app/prenotazioni?status=REJECTED');
        await expect(page.getByTestId('reservation-card').filter({ hasText: 'Nadia Cardtest' }).first()).toBeVisible();

        // Telefono: tre card compatte, la richiesta con le azioni.
        await page.setViewportSize(PHONE);
        await page.goto('/app');
        await page.waitForLoadState('networkidle');
        for (const kpi of ['kpi-arrivals-phone', 'kpi-departures-phone', 'kpi-todo-phone']) {
            await expect(page.getByTestId(kpi)).toBeVisible();
        }
        await expect(page.getByTestId('kpi-occupancy')).toBeHidden();
        await expectNoHorizontalScroll(page);
        await snap(page, 'm12-oggi-telefono');
        await context.close();
    });

    test('12.4: calendario a 14 giorni da computer e mese di un\'unità dal telefono', async ({ page }) => {
        await page.setViewportSize(DESKTOP);
        await signIn(page);
        await page.goto('/app/calendario');
        const timeline = page.getByTestId('calendar-timeline');
        await expect(timeline).toBeVisible();
        await page.waitForLoadState('networkidle');

        // Tutte le unità, una riga ciascuna; filtro per struttura con le pillole.
        const rows = timeline.getByTestId('calendar-row');
        await expect(rows.and(page.locator('[data-unit="Bilocale Vista Mare"]'))).toBeVisible();
        await expect(rows.and(page.locator('[data-unit="Appartamento Golden"]'))).toBeVisible();
        const all = await rows.count();
        await page.getByTestId('calendar-property').getByRole('button', { name: 'Casa Demo Alghero' }).click();
        await expect(page.getByTestId('calendar-property').getByRole('button', { name: 'Casa Demo Alghero' })).toHaveAttribute('aria-pressed', 'true');
        await expect(rows).toHaveCount(2);
        await page.getByTestId('calendar-property').getByRole('button', { name: 'Tutte le strutture' }).click();
        await expect(rows).toHaveCount(all);

        // Le barre hanno nome accessibile con stato e date; le prenotazioni portano al dettaglio.
        await expect(timeline.getByTestId('calendar-bar').first()).toHaveAttribute('title', / · .+ · /);
        await snap(page, 'm12-calendario');

        // Notte libera → modulo del blocco con unità e data; blocco creato, poi rimosso dal suo dettaglio.
        const golden = rows.and(page.locator('[data-unit="Appartamento Golden"]'));
        const free = golden.getByRole('button', { name: /^Nuovo blocco dal / }).last();
        const label = (await free.getAttribute('aria-label')) ?? '';
        await free.click();
        const form = page.getByTestId('block-form');
        await expect(form.getByLabel('Prima notte')).toBeFocused();
        await expect(form.getByLabel('Unità')).toHaveValue(/.+/);
        await form.getByLabel('Nota interna').fill('Prova M12');
        await form.getByRole('button', { name: 'Blocca le date' }).click();
        await expect(form.getByRole('status')).toHaveText('Date bloccate.');
        const block = golden.getByTestId('calendar-block').filter({ hasText: 'Prova M12' });
        await expect(block).toBeVisible();
        expect(label).toContain('Appartamento Golden');
        await block.click();
        await page.getByTestId('remove-block').click();
        await page.getByRole('dialog').getByRole('button', { name: 'Rimuovi il blocco' }).click();
        await expect(golden.getByTestId('calendar-block').filter({ hasText: 'Prova M12' })).toHaveCount(0);

        // Periodo successivo e ritorno a oggi.
        const description = await page.locator('header p').last().textContent();
        await page.getByRole('button', { name: '14 giorni successivi' }).click();
        await expect(page.locator('header p').last()).not.toHaveText(description ?? '');
        await page.getByRole('button', { name: 'Oggi', exact: true }).click();
        await expect(page.locator('header p').last()).toHaveText(description ?? '');

        // Telefono: mese di un'unità scelta con le pillole, elenco del mese.
        await page.setViewportSize(PHONE);
        await expect(page.getByTestId('calendar-month')).toBeVisible();
        await expect(timeline).toHaveCount(0);
        await page.getByTestId('calendar-unit').getByRole('button', { name: /Bilocale Vista Mare/ }).click();
        await expect(page.getByTestId('calendar-unit').getByRole('button', { name: /Bilocale Vista Mare/ })).toHaveAttribute('aria-pressed', 'true');
        // La prima prenotazione del seed per il Bilocale arriva al giorno +5 (DemoSeeder, gateway finto):
        // si apre il mese che la contiene (parametro month della vista mese), così il test non dipende dal
        // giorno del mese. Negli ultimi giorni del mese quello corrente non ha prenotazioni del Bilocale.
        const month = new URL(page.url());
        month.searchParams.set('month', inDays(5));
        await page.goto(month.toString());
        await expect(page.getByTestId('calendar-unit').getByRole('button', { name: /Bilocale Vista Mare/ })).toHaveAttribute('aria-pressed', 'true');
        await expect(page.getByRole('heading', { name: 'In questo mese', level: 2 })).toBeVisible();
        await expect(page.getByTestId('calendar-reservation').first()).toBeVisible();
        await expect(page.locator('[data-testid="calendar-grid"] [data-night]:not(button)').first()).toBeVisible();
        await expectNoHorizontalScroll(page);
        await snap(page, 'm12-calendario-telefono');
    });

    test('12.5: prenotazioni a card con filtri a pillole e dettaglio a card', async ({ page }) => {
        await page.setViewportSize(DESKTOP);
        await signIn(page);
        await page.goto('/app/prenotazioni');
        const list = page.getByTestId('reservations-table');
        await expect(list.getByTestId('reservation-card').first()).toBeVisible();

        // Pillole di stato con il conteggio; "Tutte" mostra anche le confermate.
        const tabs = page.getByTestId('reservation-tabs');
        await tabs.getByRole('button', { name: /^Tutte/ }).click();
        await expect(tabs.getByRole('button', { name: /^Tutte/ })).toHaveAttribute('aria-pressed', 'true');
        await expect(list.getByTestId('reservation-card').first()).toBeVisible();

        // Le confermate hanno azioni (cancella, modifica): servono per la barra fissa da telefono.
        await tabs.getByRole('button', { name: /^Confermate/ }).click();
        await expect(tabs.getByRole('button', { name: /^Confermate/ })).toHaveAttribute('aria-pressed', 'true');

        // Da 1280 px il nome apre il riepilogo laterale; il codice porta al dettaglio.
        const first = list.getByTestId('reservation-card').first();
        await first.getByTestId('reservation-select').click();
        await expect(first.getByTestId('reservation-select')).toHaveAttribute('aria-pressed', 'true');
        await snap(page, 'm12-prenotazioni');

        // Ricerca per codice: una sola card.
        const code = ((await first.locator('.font-mono').textContent()) ?? '').trim();
        await page.getByLabel('Codice prenotazione').fill(code);
        await page.getByRole('button', { name: 'Filtra' }).click();
        await expect(list.getByTestId('reservation-card')).toHaveCount(1);

        // Dettaglio: card di soggiorno, importi, ospite e cronologia.
        await list.getByRole('link', { name: code }).click();
        await expect(page.getByTestId('reservation-code')).toHaveText(code);
        for (const title of ['Soggiorno', 'Importi', 'Pagamenti', 'Ospite', 'Cronologia']) {
            await expect(page.getByRole('heading', { name: title, level: 2, exact: true })).toBeVisible();
        }
        await expect(page.getByTestId('price-lines')).toBeVisible();
        await expect(page.getByRole('progressbar')).toHaveAttribute('aria-valuenow', /^\d+$/);
        await expect(page.getByTestId('history').locator('li').first()).toBeVisible();
        await snap(page, 'm12-dettaglio');

        // Telefono: azioni fisse sopra la barra in basso, senza coprirla; il modulo si apre nella card.
        await page.setViewportSize(PHONE);
        const actions = page.getByTestId('reservation-actions');
        await expect(actions.getByTestId('action-cancel')).toBeVisible();
        const bar = await actions.boundingBox();
        const tabBar = await page.getByTestId('tab-bar').boundingBox();
        expect((bar?.y ?? 0) + (bar?.height ?? 0)).toBeLessThanOrEqual((tabBar?.y ?? 0) + 1);
        expect((bar?.y ?? 0) + (bar?.height ?? 0)).toBeGreaterThan(PHONE.height - 200);
        // Il modulo si apre nella card, senza cambiare nulla finché non si conferma.
        await actions.getByTestId('action-modify').click();
        await expect(page.getByTestId('action-form')).toBeVisible();
        await expect(actions.getByTestId('action-modify')).toHaveAttribute('aria-expanded', 'true');
        await expectNoHorizontalScroll(page);
        await snap(page, 'm12-dettaglio-telefono');

        // Elenco da telefono: la card intera apre il dettaglio.
        await page.goto('/app/prenotazioni');
        await expect(list.getByTestId('reservation-card').first()).toBeVisible();
        await expectNoHorizontalScroll(page);
        await snap(page, 'm12-prenotazioni-telefono');
    });

    test('12.6: strutture a card con foto, stato, unità e azioni', async ({ page }) => {
        await page.setViewportSize(DESKTOP);
        await signIn(page);
        await page.goto('/app/strutture');
        const card = page.getByTestId('property-card').filter({ hasText: 'Casa Demo Alghero' });
        await expect(card).toBeVisible();
        await expect(card.getByTestId('property-card-status')).toHaveText('Pubblicata');
        await expect(card.getByText(/^\d+ unità$/)).toHaveText('2 unità');
        // La struttura creata dallo spec di M2 ha la foto caricata lì: la card la usa come copertina.
        await expect(page.getByTestId('property-card').locator('img').first()).toHaveAttribute('src', /.+/);
        await snap(page, 'm12-strutture');

        // "Link e QR" apre la pagina delle prenotazioni dirette della struttura; "Gestisci" la sua scheda.
        await card.getByRole('link', { name: 'Link e QR di Casa Demo Alghero' }).click();
        await expect(page).toHaveURL(/\/app\/prenotazioni-dirette\/[0-9a-f-]{36}$/);
        await expect(page.getByTestId('direct-booking')).toBeVisible();
        await page.goBack();
        await card.getByRole('link', { name: 'Gestisci Casa Demo Alghero' }).click();
        await expect(page).toHaveURL(/\/app\/strutture\/[0-9a-f-]{36}$/);
        await expect(page.getByTestId('property-status')).toHaveText('Pubblicata');

        // Telefono: una colonna, nessuno scorrimento orizzontale.
        await page.setViewportSize(PHONE);
        await page.goto('/app/strutture');
        await expect(page.getByTestId('property-card').first()).toBeVisible();
        await expectNoHorizontalScroll(page);
        await snap(page, 'm12-strutture-telefono');
    });

    test('12.7: pagine restanti a card, da computer e da telefono', async ({ page }) => {
        test.setTimeout(240_000);
        await page.setViewportSize(DESKTOP);
        await signIn(page);

        // Scheda della struttura e di un'unità, dagli ID reali.
        await page.goto('/app/strutture');
        await page.getByTestId('property-card').filter({ hasText: 'Casa Demo Alghero' }).getByRole('link', { name: /^Gestisci/ }).click();
        await expect(page).toHaveURL(/\/app\/strutture\/[0-9a-f-]{36}$/);
        const propertyPath = new URL(page.url()).pathname.replace(/^\/app/, '');
        await page.getByRole('link', { name: 'Bilocale Vista Mare' }).first().click();
        await expect(page).toHaveURL(/\/app\/unita\/[0-9a-f-]{36}$/);
        const unitPath = new URL(page.url()).pathname.replace(/^\/app/, '');

        const pages: [string, string, string][] = [
            ['preventivi', '/preventivi', 'Preventivi'],
            ['pagamenti', '/pagamenti', 'Pagamenti'],
            ['calendari', '/calendari', 'Calendari OTA'],
            ['prenotazioni-dirette', '/prenotazioni-dirette', 'Prenotazioni dirette'],
            ['metriche', '/metriche', 'Metriche'],
            ['conflitti', '/conflitti', 'Conflitti'],
            ['accessi-supporto', '/accessi-supporto', 'Accessi di supporto'],
            ['account', '/account', 'Account'],
            ['struttura', propertyPath, 'Casa Demo Alghero'],
            ['unita', unitPath, 'Bilocale Vista Mare'],
        ];

        for (const [viewport, suffix] of [[DESKTOP, ''], [PHONE, '-telefono']] as const) {
            await page.setViewportSize(viewport);
            for (const [name, path, heading] of pages) {
                await page.goto(`/app${path}`);
                await expect(page.getByRole('heading', { level: 1 })).toContainText(heading);
                await page.waitForLoadState('networkidle');
                await expectNoHorizontalScroll(page);
                await snap(page, `m12-${name}${suffix}`);
            }
        }
    });
});
