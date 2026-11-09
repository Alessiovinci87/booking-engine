<?php

namespace App\Domain\Communications;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Date leggibili nelle email (verifica pre-pilota, osservazioni minori): italiano "10/07/2027",
 * inglese "10 July 2027". Le date di soggiorno sono giorni di calendario e non hanno fuso; gli istanti
 * (scadenze) si mostrano nel fuso della struttura.
 */
final class EmailDates
{
    public static function date(CarbonInterface $date, string $locale): string
    {
        $date = CarbonImmutable::instance($date);

        // format('F') dà sempre il nome inglese del mese, qualunque sia la lingua dell'applicazione.
        return $locale === 'en' ? $date->format('j F Y') : $date->format('d/m/Y');
    }

    public static function dateTime(CarbonInterface $instant, string $locale, string $timezone): string
    {
        $local = CarbonImmutable::instance($instant)->setTimezone($timezone);

        return self::date($local, $locale).($locale === 'en' ? ', ' : ' ').$local->format('H:i');
    }
}
