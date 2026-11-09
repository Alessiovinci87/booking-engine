/**
 * Date dei test E2E nel fuso della struttura demo (issue #92).
 *
 * Il DemoSeeder calcola i giorni da "oggi" in Europe/Rome (DemoSeeder::TIMEZONE), non nel fuso
 * dell'applicazione (UTC) né in quello del computer che lancia Playwright. Qui si usa lo stesso fuso,
 * così tra le 00:00 e le 01:00 (02:00 con l'ora legale) seeder e test parlano dello stesso giorno.
 * global-setup.ts confronta la data di riferimento stampata dal seeder con demoToday().
 */
export const DEMO_TIMEZONE = 'Europe/Rome';

/** Oggi nel fuso della struttura demo, come YYYY-MM-DD. */
export function demoToday(now: Date = new Date()): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: DEMO_TIMEZONE, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
}

/** Oggi + n giorni nel fuso della struttura demo, come YYYY-MM-DD (aritmetica di calendario, senza orari). */
export function inDays(days: number, now: Date = new Date()): string {
    const date = new Date(`${demoToday(now)}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);

    return date.toISOString().slice(0, 10);
}
