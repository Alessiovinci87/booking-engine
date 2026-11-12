<?php

namespace App\Domain\Tenancy\Auth;

use Illuminate\Contracts\Validation\UncompromisedVerifier;
use LogicException;

/**
 * Controllo finto delle password compromesse, solo per gli E2E (`PASSWORD_COMPROMISED_CHECK=fake`): non
 * chiama Have I Been Pwned e risponde subito. Ogni password è "non compromessa", tranne quelle di
 * COMPROMISED, che servono a verificare il messaggio all'utente.
 *
 * Ammesso solo negli ambienti `local` e `testing`: altrove (staging, produzione) la costruzione fallisce,
 * così il controllo vero (PwnedPasswordsVerifier, 08) non si può spegnere per errore di configurazione.
 */
final class FakeCompromisedPasswordsVerifier implements UncompromisedVerifier
{
    /** @var list<string> */
    public const ALLOWED_ENVIRONMENTS = ['local', 'testing'];

    /** @var list<string> */
    public const COMPROMISED = ['password-compromessa-e2e'];

    public function __construct(string $environment)
    {
        if (! in_array($environment, self::ALLOWED_ENVIRONMENTS, true)) {
            throw new LogicException("Il controllo finto delle password compromesse non è ammesso nell'ambiente \"{$environment}\".");
        }
    }

    /**
     * @param  array{value: mixed, threshold: int}  $data
     */
    public function verify($data): bool
    {
        $value = (string) $data['value'];

        return $value !== '' && ! in_array($value, self::COMPROMISED, true);
    }
}
