<?php

namespace App\Domain\Tenancy\Auth;

use App\Domain\Tenancy\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;

/**
 * Stato di sicurezza della sessione del pannello (08): istante del login, ultima attività, MFA
 * verificata, ultima conferma della password. Solo timestamp, nessun segreto.
 */
final class PanelSession
{
    private const AUTHENTICATED_AT = 'panel.authenticated_at';

    /** Inizio della sessione in microsecondi, per il confronto con `users.sessions_revoked_at`. */
    private const AUTHENTICATED_AT_US = 'panel.authenticated_at_us';

    private const LAST_ACTIVITY_AT = 'panel.last_activity_at';

    private const MFA_VERIFIED_AT = 'panel.mfa_verified_at';

    /** Come è stata verificata la MFA: codice (TOTP o recupero) oppure dispositivo ricordato (ADR-0026). */
    private const MFA_METHOD = 'panel.mfa_method';

    public const MFA_BY_CODE = 'code';

    public const MFA_BY_TRUSTED_DEVICE = 'trusted_device';

    private const PASSWORD_CONFIRMED_AT = 'panel.password_confirmed_at';

    private const REVOCATION_ACK = 'panel.revocation_ack';

    /** Risposta senza cookie di sessione né XSRF-TOKEN (sessione revocata chiusa, vedi withoutCookies). */
    private const WITHOUT_COOKIES = 'panel.without_cookies';

    /** Istante (secondi) in cui il cambio password ha sostituito questa sessione con una nuova (vedi supersede). */
    private const SUPERSEDED_AT = 'panel.superseded_at';

    public function __construct(private readonly Session $session) {}

    public function start(): void
    {
        $instant = CarbonImmutable::now();
        $now = $instant->getTimestamp();

        $this->session->put(self::AUTHENTICATED_AT, $now);
        $this->session->put(self::AUTHENTICATED_AT_US, self::microseconds($instant));
        $this->session->put(self::LAST_ACTIVITY_AT, $now);
        $this->session->forget([self::MFA_VERIFIED_AT, self::MFA_METHOD, self::PASSWORD_CONFIRMED_AT]);
    }

    public function markMfaVerified(string $method = self::MFA_BY_CODE): void
    {
        $this->session->put(self::MFA_VERIFIED_AT, CarbonImmutable::now()->getTimestamp());
        $this->session->put(self::MFA_METHOD, $method);
    }

    public function isMfaVerified(): bool
    {
        return is_int($this->session->get(self::MFA_VERIFIED_AT));
    }

    /**
     * MFA verificata e valida per l'utente: una verifica fatta col dispositivo ricordato non vale per chi ne
     * è escluso (ADR-0026 punto 3), anche se il permesso è arrivato a sessione aperta.
     */
    public function isMfaSatisfiedFor(User $user): bool
    {
        if (! $this->isMfaVerified()) {
            return false;
        }

        return $this->session->get(self::MFA_METHOD) !== self::MFA_BY_TRUSTED_DEVICE || TrustedDevices::availableFor($user);
    }

    public function markPasswordConfirmed(): void
    {
        $this->session->put(self::PASSWORD_CONFIRMED_AT, CarbonImmutable::now()->getTimestamp());
    }

    public function passwordConfirmedWithin(int $seconds): bool
    {
        $at = $this->session->get(self::PASSWORD_CONFIRMED_AT);

        return is_int($at) && CarbonImmutable::now()->getTimestamp() - $at < $seconds;
    }

    /**
     * La sessione è scaduta per inattività o per durata assoluta (08: 2 h e 12 h).
     */
    public function isExpired(int $idleSeconds, int $absoluteSeconds): bool
    {
        $now = CarbonImmutable::now()->getTimestamp();
        $authenticatedAt = $this->session->get(self::AUTHENTICATED_AT);
        $lastActivityAt = $this->session->get(self::LAST_ACTIVITY_AT);

        if (! is_int($authenticatedAt) || ! is_int($lastActivityAt)) {
            return true;
        }

        return $now - $lastActivityAt >= $idleSeconds || $now - $authenticatedAt >= $absoluteSeconds;
    }

    /**
     * La sessione è iniziata non dopo la revoca delle sessioni dell'utente (6.10 user:reset-mfa, 6.11
     * password). Confronto al microsecondo (ADR-0016): una sessione aperta subito dopo la revoca resta
     * aperta. Una sessione senza l'istante in microsecondi (aperta prima di questa versione) usa l'inizio
     * del suo secondo: nel dubbio si chiude.
     */
    public function startedNotAfter(CarbonImmutable $revokedAt): bool
    {
        $startedUs = $this->session->get(self::AUTHENTICATED_AT_US);
        $authenticatedAt = $this->session->get(self::AUTHENTICATED_AT);

        if (! is_int($startedUs)) {
            if (! is_int($authenticatedAt)) {
                return true;
            }

            $startedUs = $authenticatedAt * 1_000_000;
        }

        return $startedUs <= self::microseconds($revokedAt);
    }

    /**
     * La sessione corrente prende atto di una revoca che ha causato lei stessa (6.11, cambio password):
     * resta aperta, con la MFA già verificata, mentre tutte le altre sessioni si chiudono.
     */
    public function acknowledgeRevocation(CarbonImmutable $revokedAt): void
    {
        $this->session->put(self::REVOCATION_ACK, self::microseconds($revokedAt));
    }

    /** La revoca indicata è quella di cui questa sessione ha preso atto (vedi acknowledgeRevocation). */
    public function hasAcknowledged(CarbonImmutable $revokedAt): bool
    {
        return $this->session->get(self::REVOCATION_ACK) === self::microseconds($revokedAt);
    }

    /**
     * La risposta non emette né il cookie di sessione né XSRF-TOKEN. Si usa quando una richiesta arriva
     * con una sessione revocata: la vecchia sessione si chiude sul server, ma il browser può avere già
     * il cookie della sessione nuova (6.11: la richiesta è partita prima del cambio password ed è
     * arrivata dopo). Un cookie nuovo lo sostituirebbe con una sessione vuota. Letto da
     * App\Http\Middleware\{StartSession, ValidateCsrfToken}.
     */
    public function withoutCookies(): void
    {
        $this->session->put(self::WITHOUT_COOKIES, true);
    }

    public function cookiesSuppressed(): bool
    {
        return $this->session->get(self::WITHOUT_COOKIES) === true || $this->isSupersededRecently();
    }

    /**
     * Dopo il cambio password (6.11, ADR-0028): sotto il vecchio ID della sessione che ha fatto il cambio
     * resta solo un segno, senza utente, MFA né altri dati. Ogni richiesta partita prima del cambio con il
     * vecchio cookie, e arrivata dopo, trova il segno e risponde senza cookie, non solo la prima: prima la
     * prima chiudeva la sessione e le successive ricevevano una sessione nuova e vuota, che nel browser
     * sostituiva quella rigenerata. Il segno vale `security.session.superseded_grace_seconds`; dopo, il
     * vecchio cookie riceve di nuovo una sessione nuova, così un browser rimasto con quel cookie non resta
     * bloccato.
     */
    public static function supersede(Session $current, string $previousId): void
    {
        if ($previousId === '' || $previousId === $current->getId()) {
            return;
        }

        $tombstone = clone $current;
        $tombstone->setId($previousId);
        $tombstone->flush();
        $tombstone->put(self::SUPERSEDED_AT, CarbonImmutable::now()->getTimestamp());
        $tombstone->save();
    }

    /** La sessione è il segno lasciato dal cambio password ed è ancora nella finestra delle richieste in ritardo. */
    public function isSupersededRecently(): bool
    {
        $at = $this->session->get(self::SUPERSEDED_AT);

        return is_int($at)
            && CarbonImmutable::now()->getTimestamp() - $at < (int) config('security.session.superseded_grace_seconds');
    }

    private static function microseconds(CarbonImmutable $instant): int
    {
        return (int) $instant->format('Uu');
    }

    public function touch(): void
    {
        $this->session->put(self::LAST_ACTIVITY_AT, CarbonImmutable::now()->getTimestamp());
    }
}
