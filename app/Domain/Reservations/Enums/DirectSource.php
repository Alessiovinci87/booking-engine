<?php

namespace App\Domain\Reservations\Enums;

/**
 * Provenienza di una prenotazione diretta dalla pagina ospite (10.1, ADR-0022): il parametro `?da=` del
 * link che il gestore ha messo sul suo sito, su Google, sui social, in un messaggio o sul QR. È
 * un'etichetta del canale scelta dal gestore, non un dato dell'ospite.
 */
enum DirectSource: string
{
    case SITO = 'sito';
    case GOOGLE = 'google';
    case INSTAGRAM = 'instagram';
    case FACEBOOK = 'facebook';
    case WHATSAPP = 'whatsapp';
    case QR = 'qr';
    case EMAIL = 'email';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s): string => $s->value, self::cases());
    }
}
