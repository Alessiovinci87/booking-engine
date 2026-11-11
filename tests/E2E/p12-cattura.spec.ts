import { mkdirSync } from 'node:fs';

import { expect, type Page, test } from '@playwright/test';

import { artisan } from './support/artisan';
import { restoreSharedState } from './support/state';
import { secondsLeftInStep, totp } from './support/totp';

// Segreto MFA e password del demo anche in un worker riavviato dopo un fallimento (support/state.ts).
restoreSharedState();

/*
 * M12 (ADR-0024): screenshot "prima" e "dopo" delle sei schermate dei mockup (Oggi, Calendario,
 * Prenotazioni, Dettaglio prenotazione, Strutture, Altro) e dell'area della piattaforma, su computer
 * (1440) e telefono (390), per il rapporto. Gira solo con M12_SHOTS=prima|dopo; la cartella
 * storage/m12 non si committa.
 */
const PHASE = process.env.M12_SHOTS;
const OWNER_EMAIL = 'proprietario.demo@example.test';

test.describe.configure({ mode: 'serial' });
test.skip(PHASE === undefined, 'Solo con M12_SHOTS=prima|dopo.');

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

async function firstReservationId(page: Page): Promise<string> {
    const response = await page.request.get('/api/v1/admin/reservations?status[]=CONFIRMED', { headers: { Accept: 'application/json', Referer: page.url() } });

    return ((await response.json()) as { data: Array<{ id: string }> }).data[0]?.id ?? '';
}

for (const [device, width, height] of [['computer', 1440, 900], ['telefono', 390, 844]] as const) {
    test(`schermate M12 ${PHASE ?? ''}, ${device}`, async ({ page }) => {
        test.setTimeout(240_000);
        const dir = `storage/m12/${PHASE}`;
        mkdirSync(dir, { recursive: true });
        artisan(['platform:admin', OWNER_EMAIL]);
        await page.setViewportSize({ width, height });
        await signIn(page);
        const reservation = await firstReservationId(page);

        const pages: Array<[string, string]> = [
            ['oggi', '/app'],
            ['calendario', '/app/calendario'],
            ['prenotazioni', '/app/prenotazioni'],
            ['dettaglio-prenotazione', `/app/prenotazioni/${reservation}`],
            ['strutture', '/app/strutture'],
            ['altro', '/app/altro'],
            ['piattaforma-riepilogo', '/app/piattaforma'],
            ['piattaforma-clienti', '/app/piattaforma/clienti'],
            ['piattaforma-scheda-cliente', '/app/piattaforma/clienti/demo-alghero'],
            ['piattaforma-amministratori', '/app/piattaforma/amministratori'],
        ];

        for (const [name, path] of pages) {
            await page.goto(path);
            await page.waitForLoadState('networkidle');
            await page.waitForTimeout(300);
            await page.screenshot({ path: `${dir}/${name}-${device}.png`, fullPage: true });
        }

        // Prima del restyling "Altro" non esiste: su telefono si fotografa il menu a scomparsa aperto.
        if (PHASE === 'prima' && device === 'telefono') {
            await page.goto('/app');
            await page.waitForLoadState('networkidle');
            const menu = page.locator('button[aria-controls="panel-sidebar"]');

            if (await menu.isVisible()) {
                await menu.click();
                await page.waitForTimeout(300);
                await page.screenshot({ path: `${dir}/menu-telefono.png` });
            }
        }
    });
}
