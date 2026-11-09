import type { FrameLocator, Page } from '@playwright/test';

/**
 * Sceglie un giorno nel calendario della pagina ospite. Il calendario mostra due mesi alla volta a
 * partire da quello corrente (`numberOfMonths={2}`, `pagedNavigation`): un giorno più avanti si
 * raggiunge con "Mese successivo", come farebbe l'ospite. Senza questo passo un test con date a
 * 50–60 giorni passa o fallisce a seconda del giorno del mese in cui gira.
 */
export async function pickDay(scope: Page | FrameLocator, day: string, nextMonthLabel = 'Mese successivo'): Promise<void> {
    const button = scope.locator(`[data-day="${day}"] button`);
    // isVisible() non aspetta: prima il calendario deve essere caricato (dopo la disponibilità),
    // altrimenti il giorno risulta "non visibile" e si scorre fino all'ultimo mese.
    await scope.getByTestId('calendar').getByRole('grid').first().waitFor();

    for (let i = 0; i < 12 && !(await button.isVisible()); i++) {
        await scope.getByRole('button', { name: nextMonthLabel }).click();
    }

    await button.click();
}
