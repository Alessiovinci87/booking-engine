import { expect, type Locator, type Page, test } from '@playwright/test';

import { artisan } from './support/artisan';
import { snap } from './support/screenshots';
import { secondsLeftInStep, totp } from './support/totp';
import { restoreSharedState } from './support/state';

// Segreto MFA e password del demo anche in un worker riavviato dopo un fallimento (support/state.ts).
restoreSharedState();

/*
 * M11 "Attivazione clienti e pagina del gestore" (ADR-0023), con i dati del seeder demo:
 * - 11.1–11.4 area della piattaforma: il proprietario demo diventa amministratore (platform:admin),
 *   crea un cliente, copia il link d'invito (fuori dalla produzione), registra il DPA; il gestore
 *   invitato sceglie la password e al primo accesso arriva alla configurazione della MFA;
 * - 11.5 pagina del gestore /p/demo-alghero con le strutture demo pubblicate, link con lingua e provenienza,
 *   vista incorporabile; "Prenotazioni dirette" con la destinazione "pagina del gestore".
 * axe gira su ogni screenshot (support/screenshots.ts), computer (1440) e telefono (390).
 * Gira dopo p10 e prima di pre-pilot-flows, che chiude il tenant demo e deve restare l'ultimo.
 */

const OWNER_EMAIL = 'proprietario.demo@example.test';
const CLIENT = { name: 'B&B Prova E2E', email: 'gestore.e2e@example.test', slug: 'bb-prova-e2e' };
/** Password del gestore invitato: solo per il database E2E, rigenerato a ogni esecuzione. */
const INVITED_PASSWORD = 'Invito-E2E-Prova-2027-Lungo';

test.describe.configure({ mode: 'serial' });

/** Per i test con l'accesso al pannello: il segreto MFA lo salva lo spec di M2 nello stesso processo. */
function requireMfaSecret(): void {
    test.skip(process.env.E2E_DEMO_MFA_SECRET === undefined, 'Serve la MFA configurata dallo spec di M2.');
}

// Seconda struttura demo pubblicata (Casa Demo Stintino): solo da qui, gli spec precedenti contano una struttura.
test.beforeAll(() => {
    artisan(['db:seed', '--class=DemoSecondPropertySeeder', '--force']);
});

async function signIn(page: Page, email = OWNER_EMAIL, password = process.env.E2E_DEMO_PASSWORD ?? ''): Promise<void> {
    await page.goto('/app');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password').fill(password);
    await page.getByRole('button', { name: 'Accedi' }).click();
}

async function signInWithMfa(page: Page): Promise<void> {
    await signIn(page);
    await page.waitForTimeout(secondsLeftInStep() * 1000 + 500);
    await page.getByLabel('Codice a 6 cifre').fill(totp(process.env.E2E_DEMO_MFA_SECRET ?? ''));
    await page.getByRole('button', { name: 'Verifica' }).click();
    await expect(page).not.toHaveURL(/\/(login|mfa)/);
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
}

/** Azione con ri-autenticazione: se il pannello chiede la password, la conferma e l'azione riparte. */
async function withReauth(page: Page, action: () => Promise<void>, done: Locator): Promise<void> {
    await action();
    const reauth = page.getByTestId('reauth');
    await expect(done.or(reauth).first()).toBeVisible();

    if (await reauth.isVisible()) {
        await reauth.getByLabel('Password').fill(process.env.E2E_DEMO_PASSWORD ?? '');
        await reauth.getByRole('button', { name: 'Conferma e continua' }).click();
        await expect(done).toBeVisible();
    }
}

async function expectNoHorizontalScroll(page: Page): Promise<void> {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow, 'scorrimento orizzontale della pagina').toBeLessThanOrEqual(0);
}

test('11.1–11.4: nuovo cliente, link d\'invito, DPA e primo accesso del gestore invitato', async ({ page, browser }) => {
    requireMfaSecret();
    artisan(['platform:admin', OWNER_EMAIL]);
    await page.setViewportSize({ width: 1440, height: 900 });
    await signInWithMfa(page);

    await page.goto('/app/piattaforma/clienti');
    await expect(page.getByRole('heading', { level: 1, name: 'Clienti' })).toBeVisible();
    await expect(page.getByTestId('platform-client-demo-alghero')).toBeVisible();
    await snap(page, 'm11-clienti');

    const form = page.getByTestId('platform-new-client');
    await form.getByLabel('Nome dell\'attività').fill(CLIENT.name);
    await form.getByLabel('Email del gestore').fill(CLIENT.email);
    await form.getByLabel('Indirizzo della pagina').fill(CLIENT.slug);
    await expect(page.getByTestId('slug-check')).toHaveText('Indirizzo disponibile.');
    await withReauth(page, () => form.getByRole('button', { name: 'Crea il cliente' }).click(), page.getByTestId('platform-client-created'));
    await expect(page.getByTestId(`platform-client-${CLIENT.slug}`).getByTestId('owner-status')).toHaveText('Invitato');

    await page.getByRole('link', { name: `Apri la scheda di ${CLIENT.name}` }).click();
    await expect(page.getByRole('heading', { level: 1, name: CLIENT.name })).toBeVisible();
    await withReauth(page, () => page.getByTestId('invitation-link').click(), page.getByTestId('invitation-link-field'));
    const link = await page.getByTestId('invitation-link-field').locator('input').inputValue();
    expect(link).toMatch(/\/app\/invito#token=[A-Za-z0-9_-]+$/);

    const dpa = page.getByTestId('platform-dpa');
    await dpa.getByLabel('Versione dell\'accordo').fill('2027-01');
    await withReauth(page, () => dpa.getByRole('button', { name: 'Registra l\'accordo' }).click(), page.getByTestId('dpa-recorded'));
    await expect(dpa).toContainText('versione 2027-01');
    await snap(page, 'm11-scheda-cliente');

    // Il gestore apre il link in un altro browser, sceglie la password e accede: prima la MFA.
    const invited = await browser.newContext();
    const guestPage = await invited.newPage();
    await guestPage.goto(link);
    await expect(guestPage.getByRole('heading', { name: 'Scegli la tua password' })).toBeVisible();
    await snap(guestPage, 'm11-invito');
    await guestPage.getByLabel('Nuova password', { exact: true }).fill(INVITED_PASSWORD);
    await guestPage.getByLabel('Ripeti la nuova password').fill(INVITED_PASSWORD);
    await guestPage.getByRole('button', { name: 'Salva la password' }).click();
    await expect(guestPage.getByTestId('invitation-done')).toBeVisible();

    await signIn(guestPage, CLIENT.email, INVITED_PASSWORD);
    await expect(guestPage.getByRole('heading', { name: 'Configura la verifica in due passaggi' })).toBeVisible();
    await snap(guestPage, 'm11-primo-accesso-mfa');
    await invited.close();

    // La scheda del cliente mostra che il gestore ha scelto la password (MFA ancora da configurare).
    await page.reload();
    await expect(page.getByTestId('owner-status')).toHaveText(/Password scelta/);
});

test('11.1–11.4 su telefono: elenco e scheda del cliente senza scorrimento orizzontale', async ({ page }) => {
    requireMfaSecret();
    await page.setViewportSize({ width: 390, height: 844 });
    await signInWithMfa(page);
    await page.goto('/app/piattaforma/clienti');
    await expect(page.getByTestId(`platform-client-${CLIENT.slug}`)).toBeVisible();
    await expectNoHorizontalScroll(page);
    await snap(page, 'm11-clienti-telefono');

    await page.getByRole('link', { name: `Apri la scheda di ${CLIENT.name}` }).click();
    await expect(page.getByTestId('platform-dpa')).toBeVisible();
    await expectNoHorizontalScroll(page);
    await snap(page, 'm11-scheda-cliente-telefono');
});

test('11.5: pagina del gestore con tutte le strutture, link con lingua e provenienza, vista incorporabile', async ({ page }) => {
    // Strutture pubblicate del demo: quella del seeder, Casa Demo Stintino e quella creata dallo spec di M2.
    const api = await page.request.get('/api/v1/public/demo-alghero?locale=it');
    expect(api.status()).toBe(200);
    const published = ((await api.json()) as { properties: unknown[] }).properties.length;
    expect(published).toBeGreaterThanOrEqual(2);

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/p/demo-alghero?da=instagram');
    await expect(page.getByRole('heading', { level: 1, name: 'Demo Alghero' })).toBeVisible();
    const cards = page.getByTestId('tenant-property');
    await expect(cards).toHaveCount(published);
    // Casa Demo Stintino: solo prezzo base 78 € a notte (DemoSecondPropertySeeder).
    await expect(cards.filter({ hasText: 'Casa Demo Stintino' }).getByTestId('price-from')).toHaveText(/^A partire da 78,00\s€ a notte$/);
    await snap(page, 'm11-pagina-gestore');

    const stintino = cards.filter({ hasText: 'Casa Demo Stintino' }).getByRole('link');
    await expect(stintino).toHaveAttribute('href', /^\/p\/demo-alghero\/casa-demo-stintino\?lang=it&da=instagram$/);
    await stintino.click();
    await expect(page).toHaveURL(/\/p\/demo-alghero\/casa-demo-stintino\?lang=it&da=instagram$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Casa Demo Stintino' })).toBeVisible();

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/p/demo-alghero?lang=en');
    await expect(page.getByText(`${published} places to stay: choose yours.`)).toBeVisible();
    await expectNoHorizontalScroll(page);
    await snap(page, 'm11-pagina-gestore-telefono');

    await page.goto('/e/demo-alghero?lang=en&da=sito');
    await expect(page.getByTestId('tenant-property')).toHaveCount(published);
    await expect(page.getByTestId('tenant-property').first().getByRole('link')).toHaveAttribute('href', /^\/e\/demo-alghero\/[a-z0-9-]+\?lang=en&da=sito$/);
});

test('11.5: Prenotazioni dirette con la destinazione "pagina del gestore"', async ({ page }) => {
    requireMfaSecret();
    await page.setViewportSize({ width: 1440, height: 900 });
    await signInWithMfa(page);
    await page.goto('/app/prenotazioni-dirette');
    await page.getByTestId('direct-property').selectOption({ label: 'La pagina del gestore (tutte le strutture)' });
    await expect(page).toHaveURL(/\/app\/prenotazioni-dirette\/tutte$/);
    await expect(page.getByTestId('direct-booking')).toHaveAttribute('data-target', 'tenant');
    await expect(page.getByTestId('direct-tenant-intro')).toBeVisible();
    await expect(page.getByTestId('direct-link-value').locator('input')).toHaveValue(/\/p\/demo-alghero\?lang=it/);
    await expect(page.getByTestId('direct-qr-preview')).toBeVisible();
    await snap(page, 'm11-prenotazioni-dirette-gestore');
});
