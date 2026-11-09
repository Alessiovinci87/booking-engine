<?php

namespace App\Domain\Payments\Stripe;

use LogicException;
use Stripe\StripeClient;

/**
 * Client dell'API di Stripe con la chiave segreta della piattaforma (05, 08). La versione dell'API è
 * fissata in config('services.stripe.api_version') e non segue la libreria (ADR-0012 punto 25): un
 * aggiornamento di stripe-php non cambia il comportamento dell'API. I retry di rete della libreria
 * riusano la stessa idempotency key. La chiave non compare mai nei messaggi d'errore.
 */
final class StripeClientFactory
{
    /** Formato di una versione fissata dell'API: data e nome della versione principale. */
    public const API_VERSION_PATTERN = '/^\d{4}-\d{2}-\d{2}\.[a-z]+$/';

    private ?StripeClient $client = null;

    public function __construct(private readonly ?string $secret, private readonly ?string $apiVersion) {}

    public function client(): StripeClient
    {
        if ($this->secret === null || $this->secret === '') {
            throw new LogicException('STRIPE_SECRET non configurata.');
        }

        if ($this->apiVersion === null || preg_match(self::API_VERSION_PATTERN, $this->apiVersion) !== 1) {
            throw new LogicException('Versione dell\'API Stripe non fissata (services.stripe.api_version).');
        }

        return $this->client ??= new StripeClient([
            'api_key' => $this->secret,
            'stripe_version' => $this->apiVersion,
            'max_network_retries' => 2,
        ]);
    }
}
