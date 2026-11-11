<?php

namespace App\Domain\Tenancy\Platform;

use Carbon\CarbonImmutable;

/**
 * Un cliente come lo vede l'area della piattaforma (11.2, ADR-0023 punto 2): solo i campi di
 * app_platform_clients() più l'email del gestore (contatto contrattuale, da `users`). Nessun dato degli
 * ospiti, delle prenotazioni o dei pagamenti.
 */
final readonly class PlatformClient
{
    public function __construct(
        public string $tenantId,
        public string $name,
        public string $slug,
        public string $status,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $dpaSignedAt,
        public ?string $dpaVersion,
        public ?string $ownerUserId,
        public ?string $ownerEmail,
        public OwnerStatus $ownerStatus,
        public ?CarbonImmutable $invitationExpiresAt,
        public bool $stripeConnected,
        public int $publishedProperties,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'status' => $this->status,
            'created_at' => $this->createdAt?->toIso8601ZuluString(),
            'owner' => [
                'email' => $this->ownerEmail,
                'status' => $this->ownerStatus->value,
                'invitation_expires_at' => $this->ownerStatus === OwnerStatus::INVITED ? $this->invitationExpiresAt?->toIso8601ZuluString() : null,
            ],
            'stripe_connected' => $this->stripeConnected,
            'published_properties' => $this->publishedProperties,
            'dpa' => $this->dpaSignedAt === null ? null : [
                'signed_at' => $this->dpaSignedAt->toDateString(),
                'version' => $this->dpaVersion,
            ],
        ];
    }
}
