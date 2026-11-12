import { expect, type Locator, type Page, test } from '@playwright/test';

import { artisan } from './support/artisan';
import { snap } from './support/screenshots';
import { restoreSharedState } from './support/state';
import { secondsLeftInStep, totp } from './support/totp';

// Segreto MFA e password del demo anche in un worker riavviato dopo un fallimento (support/state.ts).
restoreSharedState();

/*
 * M12, area della piattaforma (ADR-0024, 12.8–12.10): amministratori (invito, primo accesso con MFA,
 * revoca), riepilogo con soli totali e stati, area a card su computer e telefono; isolamento (un gestore
 * non vede l'area, un amministratore non vede i dati dei clienti) e divieto di togliere il proprio
 * permesso. Ogni snap() controlla anche axe. Dopo p11 (proprietario demo amministratore) e prima di
 * pre-pilot-flows, che chiude il tenant demo.
 */

const OWNER_EMAIL = 'proprietario.demo@example.test';
const NEW_ADMIN = 'admin.e2e@example.test';
/** Password del nuovo amministratore: solo per il database E2E, rigenerato a ogni esecuzione. */
const NEW_ADMIN_PASSWORD = 'Amministratore-E2E-Prova-2027';
const PHONE = { width: 390, height: 844 };
/** Colori delle due aree (theme.css): host-* per il pannello, platform-* (blu) per l'area. */
const HOST_700 = 'rgb(15, 118, 110)';
const HOST_900 = 'rgb(19, 78, 74)';
const PLATFORM_700 = 'rgb(29, 78, 216)';
const PLATFORM_900 = 'rgb(30, 58, 138)';
const DESKTOP = { width: 1440, height: 900 };

test.describe.configure({ mode: 'serial' });

async function signIn(page: Page, email: string, password: string): Promise<void> {
    await page.goto('/app');
    await page.getByLabel('Email').fill(email);
    await page.getByLabel('Password').fill(password);
    await page.getByRole('button', { name: 'Accedi' }).click();
}

async function signInOwner(page: Page): Promise<void> {
    await signIn(page, OWNER_EMAIL, process.env.E2E_DEMO_PASSWORD ?? '');
    await page.waitForTimeout(secondsLeftInStep() * 1000 + 500);
    await page.getByLabel('Codice a 6 cifre').fill(totp(process.env.E2E_DEMO_MFA_SECRET ?? ''));
    await page.getByRole('button', { name: 'Verifica' }).click();
    await expect(page).not.toHaveURL(/\/(login|mfa)/);
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
}

/** Azione con ri-autenticazione: se il pannello chiede la password, la conferma e l'azione riparte. */
async function withReauth(page: Page, action: () => Promise<void>, done: Locator, password = process.env.E2E_DEMO_PASSWORD ?? ''): Promise<void> {
    await action();
    const reauth = page.getByTestId('reauth');
    await expect(done.or(reauth).first()).toBeVisible();

    if (await reauth.isVisible()) {
        await reauth.getByLabel('Password').fill(password);
        await reauth.getByRole('button', { name: 'Conferma e continua' }).click();
        await expect(done).toBeVisible();
    }
}

async function expectNoHorizontalScroll(page: Page): Promise<void> {
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow, 'scorrimento orizzontale della pagina').toBeLessThanOrEqual(0);
}

test.describe('M12 area della piattaforma', () => {
    test.skip(() => process.env.E2E_DEMO_MFA_SECRET === undefined, 'Serve la MFA configurata dallo spec di M2.');

    test.beforeAll(() => {
        artisan(['platform:admin', OWNER_EMAIL]);
    });

    test('12.8: nuovo amministratore con invito, primo accesso con MFA, nessun dato dei clienti, revoca', async ({ page, browser }) => {
        test.setTimeout(240_000);
        await page.setViewportSize(DESKTOP);
        await signInOwner(page);
        await page.goto('/app/piattaforma/amministratori');
        await expect(page.getByRole('heading', { level: 1, name: 'Amministratori' })).toBeVisible();

        // Il proprio permesso non si toglie: nessun pulsante sulla propria card.
        const self = page.getByTestId('platform-admin').filter({ hasText: OWNER_EMAIL });
        await expect(self).toContainText('(tu)');
        await expect(self.getByTestId('platform-admin-status')).toHaveText('Attivo');
        await expect(self.getByTestId('platform-admin-revoke')).toHaveCount(0);

        // Invito con conferma della password; link copiabile fuori dalla produzione.
        const form = page.getByTestId('platform-admin-invite');
        await form.getByLabel('Email').fill(NEW_ADMIN);
        await withReauth(page, () => form.getByRole('button', { name: 'Invita' }).click(), page.getByTestId('platform-admin-invited'));
        const card = page.getByTestId('platform-admin').filter({ hasText: NEW_ADMIN });
        await expect(card.getByTestId('platform-admin-status')).toHaveText('Invitato');
        await expect(card).toContainText('Non è ancora entrato');
        await withReauth(page, () => card.getByTestId('platform-admin-link').click(), card.getByTestId('platform-admin-link-field'));
        const link = await card.getByTestId('platform-admin-link-field').locator('input').inputValue();
        expect(link).toMatch(/\/app\/invito#token=[A-Za-z0-9_-]+$/);
        await snap(page, 'm12-amministratori');

        // Il nuovo amministratore sceglie la password dalla stessa pagina degli inviti, poi configura la MFA.
        const other = await browser.newContext({ viewport: DESKTOP, locale: 'it-IT', timezoneId: 'Europe/Rome' });
        const admin = await other.newPage();
        await admin.goto(link);
        await admin.getByLabel('Nuova password', { exact: true }).fill(NEW_ADMIN_PASSWORD);
        await admin.getByLabel('Ripeti la nuova password').fill(NEW_ADMIN_PASSWORD);
        await admin.getByRole('button', { name: 'Salva la password' }).click();
        await expect(admin.getByTestId('invitation-done')).toBeVisible();

        await signIn(admin, NEW_ADMIN, NEW_ADMIN_PASSWORD);
        await expect(admin.getByRole('heading', { name: 'Configura la verifica in due passaggi' })).toBeVisible();
        const secret = ((await admin.locator('code').textContent()) ?? '').replace(/\s/g, '');
        await admin.getByLabel('Codice a 6 cifre').fill(totp(secret));
        await admin.getByRole('button', { name: 'Attiva' }).click();
        await admin.getByLabel('Ho salvato i codici di recupero').check();
        await admin.getByRole('button', { name: 'Vai al pannello' }).click();

        // Senza tenant arriva all'area della piattaforma; i dati dei clienti non gli rispondono.
        await expect(admin).toHaveURL(/\/app\/piattaforma/);
        await expect(admin.getByTestId('platform-area')).toBeVisible();
        // Non è gestore di nessun cliente: nessun "Torna al pannello", né nel menu né nella barra in basso.
        await expect(admin.getByRole('heading', { level: 1 })).toBeVisible();
        await expect(admin.getByTestId('platform-back-to-panel')).toHaveCount(0);
        await expect(admin.getByTestId('platform-tab-back-to-panel')).toHaveCount(0);
        for (const path of ['/api/v1/admin/reservations', '/api/v1/admin/properties', '/api/v1/admin/calendar?from=2027-01-01&to=2027-01-15']) {
            const response = await admin.request.get(path, { headers: { Accept: 'application/json', Referer: `${new URL(admin.url()).origin}/app` } });
            expect(response.status(), path).toBe(404);
        }
        await admin.goto('/app/prenotazioni');
        await expect(admin).toHaveURL(/\/app\/piattaforma/);

        // L'elenco mostra la MFA attiva e l'ultimo accesso.
        await page.reload();
        await expect(card.getByTestId('platform-admin-status')).toHaveText('Attivo');
        await expect(card.getByTestId('platform-admin-mfa')).toHaveText('Verifica in due passaggi attiva');
        await expect(card).toContainText('Ultimo accesso:');

        // Revoca con conferma: il nuovo amministratore non entra più nell'area.
        await card.getByTestId('platform-admin-revoke').click();
        await page.getByRole('dialog').getByRole('button', { name: 'Togli il permesso' }).click();
        const reauth = page.getByTestId('reauth');
        await expect(card.or(reauth).first()).toBeVisible();
        if (await reauth.isVisible()) {
            await reauth.getByLabel('Password').fill(process.env.E2E_DEMO_PASSWORD ?? '');
            await reauth.getByRole('button', { name: 'Conferma e continua' }).click();
        }
        await expect(page.getByTestId('platform-admin').filter({ hasText: NEW_ADMIN })).toHaveCount(0);
        await admin.goto('/app/piattaforma/amministratori');
        await expect(admin.getByRole('heading', { level: 1, name: 'Amministratori' })).toHaveCount(0);
        await other.close();

        // Ora il proprietario demo è l'ultimo amministratore: nessun pulsante sulla sua card e l'API rifiuta
        // la revoca anche se chiamata direttamente (password appena confermata, stessa chiave CSRF del pannello).
        await expect(page.getByTestId('platform-admin')).toHaveCount(1);
        await expect(self.getByTestId('platform-admin-revoke')).toHaveCount(0);
        const selfRevoke = await page.evaluate(async () => {
            const headers = { Accept: 'application/json' };
            const list = (await (await fetch('/api/v1/admin/platform/admins', { headers })).json()) as { data: Array<{ id: string; is_self: boolean }> };
            const me = list.data.find((row) => row.is_self)?.id ?? '';
            const xsrf = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.slice('XSRF-TOKEN='.length) ?? '');
            const response = await fetch(`/api/v1/admin/platform/admins/${me}/revoke`, {
                method: 'POST',
                headers: { ...headers, 'X-XSRF-TOKEN': xsrf, 'Idempotency-Key': crypto.randomUUID() },
            });

            return { status: response.status, code: ((await response.json()) as { error?: { code?: string } }).error?.code };
        });
        expect(selfRevoke).toEqual({ status: 409, code: 'CANNOT_REMOVE_SELF' });

        // Telefono: card senza scorrimento orizzontale.
        await page.setViewportSize(PHONE);
        await page.reload();
        await expect(self).toBeVisible();
        await expectNoHorizontalScroll(page);
        await snap(page, 'm12-amministratori-telefono');
    });

    test('12.9: riepilogo con soli totali e stati, avvisi per cliente, nessun dato degli ospiti', async ({ page }) => {
        await page.setViewportSize(DESKTOP);
        await signInOwner(page);
        await page.goto('/app/piattaforma');
        await expect(page.getByRole('heading', { level: 1, name: 'Riepilogo' })).toBeVisible();
        await expect(page.getByRole('navigation', { name: 'Menu della piattaforma' }).getByRole('link', { name: 'Riepilogo' })).toHaveAttribute('aria-current', 'page');

        // Clienti per stato e strutture pubblicate (demo: due strutture; p11: il cliente invitato).
        await expect(page.getByTestId('summary-active')).toContainText(/\d+/);
        await expect(page.getByTestId('summary-invited')).toContainText('1');
        await expect(page.getByTestId('summary-published')).toContainText(/[1-9]/);

        // Prenotazioni dirette: totale in euro e numero, mese corrente e precedente.
        await expect(page.getByTestId('summary-direct-month')).toContainText('€');
        await expect(page.getByTestId('summary-direct-month')).toContainText(/\d+ prenotazion[ei]/);
        await expect(page.getByTestId('summary-direct-previous')).toContainText('€');

        // Avvisi: il cliente di p11 ha Stripe non collegato; dal nome si apre la sua scheda.
        const alert = page.getByTestId('summary-alert-bb-prova-e2e');
        await expect(alert).toContainText('Stripe non collegato');
        await snap(page, 'm12-riepilogo');

        // Nessun dato degli ospiti né singole prenotazioni nella pagina.
        const text = (await page.locator('main').textContent()) ?? '';
        for (const forbidden of ['Giulia', 'Ferri', 'Chiara Prova', '@example.test']) {
            expect(text).not.toContain(forbidden);
        }

        await alert.getByRole('link').click();
        await expect(page).toHaveURL(/\/app\/piattaforma\/clienti\/bb-prova-e2e$/);

        await page.setViewportSize(PHONE);
        await page.goto('/app/piattaforma');
        await expect(page.getByTestId('summary-clients')).toBeVisible();
        await expectNoHorizontalScroll(page);
        await snap(page, 'm12-riepilogo-telefono');
    });

    test('12.10: area a card su computer e telefono (Riepilogo, Clienti, scheda del cliente, Amministratori)', async ({ page }) => {
        test.setTimeout(120_000);
        await page.setViewportSize(DESKTOP);
        await signInOwner(page);

        // Computer: menu laterale con le tre voci e "Torna al pannello" (il proprietario demo ha un tenant).
        await page.goto('/app/piattaforma/clienti');
        await expect(page.getByRole('heading', { level: 1, name: 'Clienti' })).toBeVisible();
        const nav = page.getByRole('navigation', { name: 'Menu della piattaforma' });
        await expect(nav.getByRole('link', { name: 'Clienti' })).toHaveAttribute('aria-current', 'page');
        for (const name of ['Riepilogo', 'Amministratori', 'Torna al pannello']) {
            await expect(nav.getByRole('link', { name })).toBeVisible();
        }
        await expect(page.getByTestId('platform-tab-bar')).toBeHidden();

        // Clienti a card: stato del gestore, Stripe, strutture e accordo sui dati in ogni card.
        const demo = page.getByTestId('platform-client-demo-alghero');
        await expect(demo.getByTestId('owner-status')).toBeVisible();
        await expect(demo).toContainText(/Stripe/);
        await expect(page.getByTestId('platform-clients').getByRole('table')).toHaveCount(0);
        await snap(page, 'm12-clienti');

        await page.getByRole('link', { name: /^Apri la scheda di / }).first().click();
        await expect(page.getByTestId('platform-client-summary')).toBeVisible();
        await expect(nav.getByRole('link', { name: 'Clienti' })).toHaveAttribute('aria-current', 'page');
        await snap(page, 'm12-scheda-cliente');

        // Telefono: barra in basso con le voci, card senza scorrimento orizzontale su tutte le pagine.
        await page.setViewportSize(PHONE);
        for (const [path, name] of [
            ['/app/piattaforma', 'Riepilogo'],
            ['/app/piattaforma/clienti', 'Clienti'],
            ['/app/piattaforma/clienti/demo-alghero', 'Clienti'],
            ['/app/piattaforma/amministratori', 'Amministratori'],
        ] as const) {
            await page.goto(path);
            await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
            const tabs = page.getByTestId('platform-tab-bar');
            await expect(tabs).toBeVisible();
            await expect(tabs.getByRole('link', { name })).toHaveAttribute('aria-current', 'page');
            await expectNoHorizontalScroll(page);
        }
        await page.goto('/app/piattaforma/clienti');
        await expect(page.getByTestId('platform-client-demo-alghero')).toBeVisible();
        await snap(page, 'm12-clienti-telefono');
        await page.goto('/app/piattaforma/clienti/demo-alghero');
        await expect(page.getByTestId('platform-dpa')).toBeVisible();
        await snap(page, 'm12-scheda-cliente-telefono');
    });

    test('collegamenti: l\'amministratore che è anche gestore va dal pannello all\'area e torna', async ({ page }) => {
        test.setTimeout(120_000);
        await page.setViewportSize(DESKTOP);
        await signInOwner(page);

        // Pannello su computer: "Area della piattaforma" nel menu laterale e la card in "Altro".
        await page.goto('/app/altro');
        await expect(page.getByRole('heading', { level: 1, name: 'Altro' })).toBeVisible();
        await expect(page.getByTestId('sidebar-platform')).toBeVisible();
        await expect(page.getByTestId('more-platform')).toBeVisible();
        // Dove sei: menu verde scuro del pannello con "Pannello host"; il collegamento all'area è già blu.
        await expect(page.getByTestId('area-label')).toHaveText('Pannello host');
        await expect(page.getByTestId('sidebar')).toHaveCSS('background-color', HOST_900);
        await expect(page.getByTestId('sidebar-platform')).toHaveCSS('background-color', PLATFORM_700);
        await snap(page, 'collegamenti-altro-amministratore');

        await page.getByTestId('sidebar-platform').click();
        await expect(page).toHaveURL(/\/app\/piattaforma$/);
        await expect(page.getByTestId('platform-area')).toBeVisible();
        await expect(page.getByTestId('area-label')).toHaveText('Dashboard amministratori');
        await expect(page.getByTestId('sidebar')).toHaveCSS('background-color', PLATFORM_900);

        // Area: "Torna al pannello" riporta a /app, nel colore del pannello.
        const back = page.getByTestId('platform-back-to-panel');
        await expect(back).toHaveText('Torna al pannello');
        await expect(back).toHaveCSS('background-color', HOST_700);
        await snap(page, 'collegamenti-area-amministratore');
        await back.click();
        await expect(page).toHaveURL(/\/app\/?$/);
        await expect(page.getByTestId('platform-area')).toHaveCount(0);

        // Telefono: la card in "Altro" porta all'area, la barra in basso dell'area riporta al pannello.
        await page.setViewportSize(PHONE);
        await page.goto('/app/altro');
        await expect(page.getByTestId('more-platform')).toBeVisible();
        await expect(page.getByTestId('area-label-phone')).toHaveText('Pannello host');
        await expect(page.getByTestId('tab-bar')).toHaveCSS('background-color', HOST_900);
        await snap(page, 'collegamenti-altro-amministratore-telefono');
        await page.getByTestId('more-platform').getByRole('link', { name: 'Area della piattaforma' }).click();
        await expect(page).toHaveURL(/\/app\/piattaforma$/);
        await expect(page.getByTestId('area-label-phone')).toHaveText('Dashboard amministratori');
        await expect(page.getByTestId('platform-tab-bar')).toHaveCSS('background-color', PLATFORM_900);
        await snap(page, 'collegamenti-area-amministratore-telefono');
        await page.getByTestId('platform-tab-back-to-panel').click();
        await expect(page).toHaveURL(/\/app\/?$/);
    });

    test('12.9: un gestore non vede l\'area della piattaforma', async ({ page }) => {
        // Il proprietario demo senza il permesso: l'area risponde "pagina non trovata", l'API 404.
        artisan(['platform:admin', OWNER_EMAIL, '--remove']);
        try {
            await page.setViewportSize(DESKTOP);
            await signInOwner(page);

            // Nessun collegamento all'area: né nel menu laterale né in "Altro", su computer e telefono.
            await page.goto('/app/altro');
            await expect(page.getByRole('heading', { level: 1, name: 'Altro' })).toBeVisible();
            await expect(page.getByTestId('more-tiles')).toBeVisible();
            await expect(page.getByTestId('sidebar-platform')).toHaveCount(0);
            await expect(page.getByTestId('more-platform')).toHaveCount(0);
            await expect(page.getByText('Area della piattaforma')).toHaveCount(0);
            await snap(page, 'collegamenti-altro-gestore');
            await page.setViewportSize(PHONE);
            await page.reload();
            await expect(page.getByTestId('more-tiles')).toBeVisible();
            await expect(page.getByTestId('more-platform')).toHaveCount(0);
            await snap(page, 'collegamenti-altro-gestore-telefono');
            await page.setViewportSize(DESKTOP);

            await page.goto('/app/piattaforma');
            await expect(page.getByTestId('platform-area')).toHaveCount(0);
            await expect(page.getByRole('heading', { level: 1 })).not.toHaveText('Riepilogo');
            const origin = new URL(page.url()).origin;
            for (const path of ['/api/v1/admin/platform/summary', '/api/v1/admin/platform/admins', '/api/v1/admin/platform/clients']) {
                const response = await page.request.get(path, { headers: { Accept: 'application/json', Referer: `${origin}/app` } });
                expect(response.status(), path).toBe(404);
            }
        } finally {
            artisan(['platform:admin', OWNER_EMAIL]);
        }
    });
});
