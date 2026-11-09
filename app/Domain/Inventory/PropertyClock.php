<?php

namespace App\Domain\Inventory;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * "Oggi" lato server nel fuso della struttura, non in UTC (verifica pre-pilota, osservazioni minori):
 * a Roma fra mezzanotte e l'una (le due d'estate) la data UTC è ancora quella di ieri.
 *
 * Restituisce la data locale a mezzanotte, confrontabile con le date di soggiorno (giorni di calendario
 * senza fuso, `[check_in, check_out)`).
 */
final class PropertyClock
{
    public static function today(string $timezone, ?CarbonInterface $now = null): CarbonImmutable
    {
        $local = CarbonImmutable::instance($now ?? CarbonImmutable::now())->setTimezone($timezone);

        return CarbonImmutable::parse($local->toDateString());
    }

    /**
     * Istante scelto dal gestore: con fuso esplicito vale quello; senza fuso è un'ora locale della
     * struttura; una data senza ora vale fino alla fine di quel giorno locale. Sempre restituito in UTC.
     */
    public static function localInstant(string $value, string $timezone): CarbonImmutable
    {
        $instant = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            ? CarbonImmutable::parse($value, $timezone)->endOfDay()->startOfSecond()
            : CarbonImmutable::parse($value, $timezone);

        return $instant->utc();
    }
}
