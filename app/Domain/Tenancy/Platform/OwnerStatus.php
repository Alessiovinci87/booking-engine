<?php

namespace App\Domain\Tenancy\Platform;

/**
 * Stato del gestore nell'elenco dei clienti (11.2–11.3, ADR-0023 punto 2).
 */
enum OwnerStatus: string
{
    /** Proprietario con MFA attiva: ha completato l'accesso. */
    case ACTIVE = 'ACTIVE';

    /** Proprietario senza MFA attiva (invito non ancora gestito). */
    case PENDING = 'PENDING';
}
