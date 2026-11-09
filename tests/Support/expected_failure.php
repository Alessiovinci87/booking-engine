<?php

use PHPUnit\Framework\AssertionFailedError;

/*
 * Test "atteso-fallito" della verifica pre-pilota (regola 10 del prompt): il comportamento richiesto
 * dalla specifica non c'è ancora e serve una decisione (issue indicata). Il test descrive il
 * comportamento giusto dentro $check:
 * - se le asserzioni falliscono (difetto ancora presente), il test passa e lo segnala;
 * - se passano (difetto corretto), il test fallisce: va tolto expectedFailure() e chiusa la issue.
 * Solo AssertionFailedError conta come "atteso": un errore diverso (eccezione, SQL) fa fallire il test.
 */
function expectedFailure(string $issue, Closure $check): void
{
    try {
        $check();
    } catch (AssertionFailedError $e) {
        expect(true)->toBeTrue(); // difetto noto ({$issue})

        return;
    }

    test()->fail("Atteso-fallito {$issue} ora passa: togliere expectedFailure() e chiudere la issue.");
}
