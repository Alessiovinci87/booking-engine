import { mkdirSync } from 'node:fs';

import { expect, type Page, test } from '@playwright/test';

import { artisan } from './support/artisan';
import { restoreSharedState } from './support/state';
import { secondsLeftInStep, totp } from './support/totp';

// Segreto MFA e password del demo anche in un worker riavviato dopo un fallimento (support/state.ts).
restoreSharedState();

/*
 * Ritocchi delle due aree (pannello host e area della piattaforma in blu): screenshot "prima" e "dopo"
 * delle pagine toccate, su computer (1440) e telefono (390), da allegare alla PR. Gira solo con
 * AREE_SHOTS=prima|dopo; i file vanno in storage/m12-aree (fuori da git e dal deploy, e fuori da
 * storage/e2e-screenshots, che il global setup svuota a ogni esecuzione).
 */
const PHASE = process.env.AREE_SHOTS;
const OWNER_EMAIL = 'proprietario.demo@example.test';

test.describe.configure({ mode: 'serial' });
test.skip(PHASE === undefined, 'Solo con AREE_SHOTS=prima|dopo.');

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

for (const [device, width, height] of [['computer', 1440, 900], ['telefono', 390, 844]] as const) {
    test(`aree ${PHASE ?? ''}, ${device}`, async ({ page }) => {
        test.setTimeout(240_000);
        const dir = `storage/m12-aree/${PHASE}`;
        mkdirSync(dir, { recursive: true });
        artisan(['platform:admin', OWNER_EMAIL]);
        await page.setViewportSize({ width, height });
        await signIn(page);

        const pages: Array<[string, string]> = [
            ['pannello-oggi', '/app'],
            ['pannello-altro', '/app/altro'],
            ['piattaforma-riepilogo', '/app/piattaforma'],
            ['piattaforma-clienti', '/app/piattaforma/clienti'],
            ['piattaforma-amministratori', '/app/piattaforma/amministratori'],
        ];

        for (const [name, path] of pages) {
            await page.goto(path);
            await page.waitForLoadState('networkidle');
            await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
            await page.waitForTimeout(300);
            await page.screenshot({ path: `${dir}/${name}-${device}.png`, fullPage: true });
        }
    });
}
