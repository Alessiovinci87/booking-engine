<?php

namespace App\Domain\Tenancy\Platform;

/**
 * Stato del gestore nell'elenco dei clienti (11.2–11.3, ADR-0023 punto 2).
 */
enum OwnerStatus: string
{
    /** Invito aperto e non scaduto. */
    case INVITED = 'INVITED';

    /** Ultimo invito scaduto senza essere usato. */
    case INVITE_EXPIRED = 'INVITE_EXPIRED';

    /** Ultimo invito annullato. */
    case INVITE_REVOKED = 'INVITE_REVOKED';

    /** Password scelta (invito accettato o "Password dimenticata"), MFA non ancora configurata. */
    case PASSWORD_SET = 'PASSWORD_SET';

    /** Proprietario con MFA attiva. */
    case ACTIVE = 'ACTIVE';

    /**
     * Dallo stato dell'ultimo invito (OPEN, EXPIRED, REVOKED, ACCEPTED o null) e dal resto. Senza invito
     * (clienti creati da riga di comando prima di M11): ACTIVE con la MFA, altrimenti PASSWORD_SET.
     */
    public static function resolve(bool $mfaEnabled, bool $passwordResetUsed, ?string $invitationStatus): self
    {
        if ($mfaEnabled) {
            return self::ACTIVE;
        }

        if ($passwordResetUsed) {
            return self::PASSWORD_SET;
        }

        return match ($invitationStatus) {
            'OPEN' => self::INVITED,
            'EXPIRED' => self::INVITE_EXPIRED,
            'REVOKED' => self::INVITE_REVOKED,
            default => self::PASSWORD_SET,
        };
    }

    /** Il gestore non ha ancora scelto la password: si può (re)inviare l'invito. */
    public function canBeInvited(): bool
    {
        return in_array($this, [self::INVITED, self::INVITE_EXPIRED, self::INVITE_REVOKED], true);
    }
}
