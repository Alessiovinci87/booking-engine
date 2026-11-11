import { expect, type Page, test } from '@playwright/test';

import { secondsLeftInStep, totp } from './support/totp';
import { restoreSharedState } from './support/state';

// Segreto MFA e password del demo anche in un worker riavviato dopo un fallimento (support/state.ts).
restoreSharedState();

/*
 * ADR-0026 — Dispositivo ricordato per la MFA nel browser:
 * - con la spunta "Non chiedere il codice…" il login successivo dallo stesso browser chiede solo la password;
 * - un altro browser (contesto nuovo, senza il cookie) chiede ancora il codice;
 * - da /app/account il dispositivo compare come "Questo dispositivo"; dopo "Revoca tutti" il codice torna.
 * Alla fine non resta nessun dispositivo ricordato, per gli spec successivi.
 * Serve la MFA configurata dallo spec di M2 nello stesso processo: npx playwright test m2-panel m6-dispositivo
 */

const OWNER_EMAIL = 'proprietario.demo@example.test';

test.describe.configure({ mode: 'serial' });

test.beforeEach(() => {
    test.skip(process.env.E2E_DEMO_MFA_SECRET === undefined, 'Serve la MFA configurata dallo spec di M2.');
});

async function enterPassword(page: Page): Promise<void> {
    await page.goto('/app/login');
    await page.getByLabel('Email').fill(OWNER_EMAIL);
    await page.getByLabel('Password', { exact: true }).fill(process.env.E2E_DEMO_PASSWORD ?? '');
    await page.getByRole('button', { name: 'Accedi' }).click();
}

/** Codice nuovo a ogni accesso: quello precedente non vale una seconda volta (anti-replay). */
async function enterMfaCode(page: Page, remember: boolean): Promise<void> {
    await expect(page.getByLabel('Codice a 6 cifre')).toBeVisible();

    if (remember) {
        await page.getByTestId('mfa-remember-device').check();
    }

    await page.waitForTimeout(secondsLeftInStep() * 1000 + 500);
    await page.getByLabel('Codice a 6 cifre').fill(totp(process.env.E2E_DEMO_MFA_SECRET ?? ''));
    await page.getByRole('button', { name: 'Verifica' }).click();
    await expect(page.getByRole('heading', { name: 'Oggi', level: 1 })).toBeVisible();
}

async function logout(page: Page): Promise<void> {
    await page.goto('/app/account');
    await page.getByRole('button', { name: 'Esci' }).first().click();
    await expect(page.getByRole('button', { name: 'Accedi' })).toBeVisible();
}

test('con la spunta il login successivo dallo stesso browser chiede solo la password', async ({ browser }) => {
    const context = await browser.newContext();
    const page = await context.newPage();

    await enterPassword(page);
    await expect(page.getByTestId('mfa-remember-device')).toBeVisible();
    await expect(page.getByText('Non chiedere il codice su questo dispositivo per 30 giorni')).toBeVisible();
    await enterMfaCode(page, true);

    // Il cookie è limitato alle rotte di accesso e non leggibile da JavaScript.
    const cookie = (await context.cookies()).find((c) => c.path === '/api/v1/admin/auth' && c.httpOnly);
    expect(cookie, 'cookie del dispositivo ricordato').toBeDefined();
    expect(cookie?.sameSite).toBe('Strict');

    await logout(page);
    await enterPassword(page);
    await expect(page.getByRole('heading', { name: 'Oggi', level: 1 })).toBeVisible();
    await expect(page.getByLabel('Codice a 6 cifre')).toHaveCount(0);

    // Un altro browser, senza il cookie, chiede ancora il codice.
    const other = await browser.newContext();
    const otherPage = await other.newPage();
    await enterPassword(otherPage);
    await expect(otherPage.getByLabel('Codice a 6 cifre')).toBeVisible();
    await other.close();

    // Dall'Account: il dispositivo è "Questo dispositivo"; "Revoca tutti" fa tornare il codice.
    await page.goto('/app/account');
    const list = page.getByTestId('trusted-devices-list');
    await expect(list.getByTestId('trusted-device-current')).toHaveCount(1);
    await page.getByTestId('trusted-devices-revoke-all').click();
    await page.getByTestId('trusted-devices-revoke-all-confirm').click();
    await expect(page.getByTestId('trusted-devices-empty')).toBeVisible();

    await logout(page);
    await enterPassword(page);
    await expect(page.getByLabel('Codice a 6 cifre')).toBeVisible();

    await context.close();
});
