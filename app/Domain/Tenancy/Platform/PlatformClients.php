<?php

namespace App\Domain\Tenancy\Platform;

use App\Domain\Tenancy\Audit\AuditActor;
use App\Domain\Tenancy\Exceptions\BusinessRuleViolation;
use App\Domain\Tenancy\Exceptions\TenantProvisioningFailed;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMember;
use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\TenantProvisioning;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Clienti dell'area della piattaforma (11.2, ADR-0023 punti 2–4).
 *
 * - L'elenco viene solo da app_platform_clients() (SECURITY DEFINER con un elenco chiuso di campi): l'area
 *   non apre il contesto di un tenant per leggere e non vede dati degli ospiti.
 * - La creazione usa TenantProvisioning con una password inutilizzabile (64 byte casuali mai mostrati): il
 *   gestore sceglie la sua con l'invito (11.3). Audit con l'amministratore come autore, mai l'email.
 */
final class PlatformClients
{
    public function __construct(private readonly TenantProvisioning $provisioning) {}

    /** @return list<PlatformClient> */
    public function all(): array
    {
        $rows = DB::select('select * from app_platform_clients(?)', [CarbonImmutable::now()->toIso8601ZuluString('microsecond')]);
        $ownerIds = array_values(array_filter(array_map(static fn (\stdClass $row): ?string => is_string($row->owner_user_id ?? null) ? $row->owner_user_id : null, $rows)));
        /** @var array<string, string> $emails */
        $emails = $ownerIds === [] ? [] : User::query()->whereIn('id', $ownerIds)->pluck('email', 'id')->all();

        return array_values(array_map(fn (\stdClass $row): PlatformClient => $this->client($row, $emails), $rows));
    }

    /**
     * Legge dal database a ogni chiamata: dopo una modifica restituisce lo stato aggiornato.
     *
     * @phpstan-impure
     */
    public function find(string $slug): ?PlatformClient
    {
        foreach ($this->all() as $client) {
            if ($client->slug === $slug) {
                return $client;
            }
        }

        return null;
    }

    /** @return array{valid: bool, available: bool} */
    public function slugCheck(string $slug): array
    {
        $valid = TenantProvisioning::slugIsValid($slug);

        return ['valid' => $valid, 'available' => $valid && ! $this->provisioning->slugIsTaken($slug)];
    }

    /**
     * Nuovo cliente con il suo gestore (OWNER). $afterCreate gira nella stessa transazione, nel contesto del
     * nuovo tenant (invito, 11.3).
     *
     * @param  (callable(Tenant, User, TenantMember): void)|null  $afterCreate
     */
    public function create(string $name, string $ownerEmail, string $slug, User $admin, ?callable $afterCreate = null): PlatformClient
    {
        try {
            $this->provisioning->create($slug, $name, $ownerEmail, self::unusablePassword(), AuditActor::user($admin->id), $afterCreate);
        } catch (TenantProvisioningFailed $e) {
            // Il formato dello slug lo controlla già la richiesta: qui restano i duplicati.
            throw BusinessRuleViolation::make(409, $e->reason() === TenantProvisioningFailed::emailTaken()->reason() ? 'USER_EMAIL_TAKEN' : 'TENANT_SLUG_TAKEN');
        }

        return $this->find($slug) ?? throw new \LogicException('Cliente appena creato non trovato');
    }

    /** Password che nessuno conosce: 64 byte casuali, scartati subito dopo l'hash. */
    private static function unusablePassword(): string
    {
        return base64_encode(random_bytes(64));
    }

    /** @param array<string, string> $emails */
    private function client(\stdClass $row, array $emails): PlatformClient
    {
        $ownerId = is_string($row->owner_user_id ?? null) ? $row->owner_user_id : null;

        return new PlatformClient(
            tenantId: (string) $row->tenant_id,
            name: (string) $row->name,
            slug: (string) $row->slug,
            status: (string) $row->status,
            createdAt: self::date($row->created_at ?? null),
            dpaSignedAt: self::date($row->dpa_signed_at ?? null),
            dpaVersion: is_string($row->dpa_version ?? null) ? $row->dpa_version : null,
            ownerUserId: $ownerId,
            ownerEmail: $ownerId === null ? null : ($emails[$ownerId] ?? null),
            ownerStatus: OwnerStatus::resolve(
                ($row->owner_mfa_enabled ?? false) === true,
                ($row->owner_password_reset_used ?? false) === true,
                is_string($row->invitation_status ?? null) ? $row->invitation_status : null,
            ),
            invitationExpiresAt: self::date($row->invitation_expires_at ?? null),
            stripeConnected: ($row->stripe_connected ?? false) === true,
            publishedProperties: (int) ($row->published_properties ?? 0),
        );
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) ? CarbonImmutable::parse($value)->utc() : null;
    }
}
