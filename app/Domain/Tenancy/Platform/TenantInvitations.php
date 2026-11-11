<?php

namespace App\Domain\Tenancy\Platform;

use App\Domain\Tenancy\Audit\AuditActor;
use App\Domain\Tenancy\Audit\AuditLogger;
use App\Domain\Tenancy\Exceptions\BusinessRuleViolation;
use App\Domain\Tenancy\Models\TenantInvitation;
use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\Outbox\Outbox;
use App\Domain\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Invito del gestore (11.3, ADR-0023 punto 4).
 *
 * - **Invio**: token di 32 byte casuali in base64url, nel database solo l'hash SHA-256 (più la copia cifrata
 *   per l'outbox), validità 72 ore; un nuovo invito annulla quello aperto. Email `account.invitation` in
 *   outbox con soli ID; audit `tenant.invitation_sent` senza email.
 * - **Reinvio e annullamento** dall'area della piattaforma, solo finché il gestore non ha scelto la
 *   password: un amministratore non può così reimpostare la password di un gestore già attivo.
 * - **Copia del link** solo con `platform.invitation_link_visible` (mai in produzione) e invito aperto.
 * - **Accettazione**: un unico esito per token sconosciuto, scaduto, usato o annullato; imposta la password,
 *   chiude le sessioni e non apre la sessione (come la reimpostazione, ADR-0016).
 *
 * Il tenant viene dallo slug (area della piattaforma, ADR-0023 punto 3) o dal token
 * (app_invitation_by_token_hash); le scritture girano sempre in TenantContext.
 */
final class TenantInvitations
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
        private readonly Outbox $outbox,
        private readonly PlatformClients $clients,
    ) {}

    /**
     * Nuovo invito per il membro, nel contesto del suo tenant (già aperto dal chiamante).
     */
    public function issue(string $memberId, string $userId, User $admin): TenantInvitation
    {
        $now = CarbonImmutable::now();
        $this->closeOpen($userId, $now);

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $invitation = new TenantInvitation;
        $invitation->forceFill([
            'member_id' => $memberId,
            'user_id' => $userId,
            'token_hash' => self::hashToken($token),
            'token_encrypted' => $token,
            'expires_at' => $now->addHours((int) config('platform.invitation_ttl_hours')),
            'created_by' => $admin->id,
        ])->save();

        $this->outbox->enqueue('account.invitation', 'account.invitation:'.$invitation->id, ['user_id' => $userId, 'invitation_id' => $invitation->id]);
        $this->audit->record('tenant.invitation_sent', 'tenant_invitation', $invitation->id, ['member_id' => $memberId], actor: AuditActor::user($admin->id));

        return $invitation;
    }

    /** Reinvio: annulla l'invito aperto e ne crea uno nuovo (nuovo token, nuove 72 ore). */
    public function resend(string $slug, User $admin): PlatformClient
    {
        $client = $this->invitable($slug);

        $this->tenantContext->run($client->tenantId, function () use ($client, $admin): void {
            $memberId = $this->ownerMemberId((string) $client->ownerUserId);
            $this->issue($memberId, (string) $client->ownerUserId, $admin);
        });

        return $this->clients->find($slug) ?? throw new \LogicException('Cliente non trovato');
    }

    /** Annullamento dell'invito aperto: il link non vale più; si può reinviare. */
    public function revoke(string $slug, User $admin): PlatformClient
    {
        $client = $this->withOpenInvitation($slug);

        $this->tenantContext->run($client->tenantId, function () use ($client, $admin): void {
            $now = CarbonImmutable::now();

            foreach ($this->openInvitations((string) $client->ownerUserId, $now) as $invitation) {
                $invitation->forceFill(['revoked_at' => $now, 'token_encrypted' => null])->save();
                $this->audit->record('tenant.invitation_revoked', 'tenant_invitation', $invitation->id, actor: AuditActor::user($admin->id));
            }
        });

        return $this->clients->find($slug) ?? throw new \LogicException('Cliente non trovato');
    }

    /**
     * Link dell'invito aperto, solo dove le email non partono davvero (ADR-0023 punto 4). Fuori da lì la
     * rotta non esiste (404).
     */
    public function link(string $slug, User $admin): string
    {
        if (! self::linkVisible()) {
            abort(404);
        }

        $client = $this->withOpenInvitation($slug);

        return $this->tenantContext->run($client->tenantId, function () use ($client, $admin): string {
            $invitation = $this->openInvitations((string) $client->ownerUserId, CarbonImmutable::now())->first()
                ?? throw BusinessRuleViolation::make(409, 'INVITATION_NOT_OPEN');

            $this->audit->record('tenant.invitation_link_copied', 'tenant_invitation', $invitation->id, actor: AuditActor::user($admin->id));

            return self::url((string) $invitation->token_encrypted);
        });
    }

    /**
     * Accettazione con il token del link e la nuova password (già validata dal chiamante). false per ogni
     * token non utilizzabile (un unico esito, INVITATION_INVALID).
     */
    public function accept(string $token, string $password): bool
    {
        $hash = self::hashToken($token);
        $tenantId = DB::selectOne('select app_invitation_by_token_hash(?) as id', [$hash])?->id;

        if (! is_string($tenantId)) {
            $this->audit->record('tenant.invitation_failed', actor: AuditActor::anonymous());

            return false;
        }

        return $this->tenantContext->run($tenantId, function () use ($hash, $password): bool {
            $now = CarbonImmutable::now();
            $invitation = TenantInvitation::query()->where('token_hash', $hash)->lockForUpdate()->firstOrFail();

            if (! $invitation->isOpen($now)) {
                $reason = match (true) {
                    $invitation->accepted_at !== null => 'used',
                    $invitation->revoked_at !== null => 'revoked',
                    default => 'expired',
                };
                $invitation->forceFill(['token_encrypted' => null])->save();
                $this->audit->record('tenant.invitation_failed', 'tenant_invitation', $invitation->id, ['reason' => $reason], actor: AuditActor::anonymous());

                return false;
            }

            $user = User::query()->lockForUpdate()->findOrFail($invitation->user_id);
            $invitation->forceFill(['accepted_at' => $now, 'token_encrypted' => null])->save();
            // Hash Argon2id dal cast del modello; le eventuali sessioni aperte si chiudono (PanelSession).
            $user->forceFill(['password_hash' => $password, 'sessions_revoked_at' => $now])->save();

            $this->audit->record('tenant.invitation_accepted', 'tenant_invitation', $invitation->id, actor: AuditActor::user($user->id));

            return true;
        });
    }

    /** Invito ancora utilizzabile per l'email dell'outbox. */
    public function usableToken(string $invitationId, string $userId): ?string
    {
        $invitation = TenantInvitation::query()->where('user_id', $userId)->find($invitationId);

        return $invitation !== null && $invitation->isOpen() ? $invitation->token_encrypted : null;
    }

    public static function url(string $token): string
    {
        return rtrim((string) config('app.url'), '/').'/app/invito#token='.$token;
    }

    public static function linkVisible(): bool
    {
        return ! app()->environment('production') && config('platform.invitation_link_visible') === true;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function invitable(string $slug): PlatformClient
    {
        $client = $this->clients->find($slug) ?? abort(404);

        if ($client->ownerUserId === null || ! $client->ownerStatus->canBeInvited()) {
            throw BusinessRuleViolation::make(409, 'OWNER_ALREADY_ACTIVE');
        }

        return $client;
    }

    private function withOpenInvitation(string $slug): PlatformClient
    {
        $client = $this->clients->find($slug) ?? abort(404);

        if ($client->ownerUserId === null || $client->ownerStatus !== OwnerStatus::INVITED) {
            throw BusinessRuleViolation::make(409, 'INVITATION_NOT_OPEN');
        }

        return $client;
    }

    private function ownerMemberId(string $userId): string
    {
        $id = DB::table('tenant_members')->where('user_id', $userId)->where('role', 'OWNER')->value('id');

        return is_string($id) ? $id : throw new \LogicException('Proprietario non trovato');
    }

    /** @return Collection<int, TenantInvitation> */
    private function openInvitations(string $userId, CarbonImmutable $now): Collection
    {
        return TenantInvitation::query()
            ->where('user_id', $userId)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', $now)
            ->lockForUpdate()
            ->get();
    }

    /** Un nuovo invito sostituisce quello aperto: annullato, token azzerato. */
    private function closeOpen(string $userId, CarbonImmutable $now): void
    {
        foreach ($this->openInvitations($userId, $now) as $invitation) {
            $invitation->forceFill(['revoked_at' => $now, 'token_encrypted' => null])->save();
        }
    }
}
