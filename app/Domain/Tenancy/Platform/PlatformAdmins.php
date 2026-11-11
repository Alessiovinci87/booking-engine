<?php

namespace App\Domain\Tenancy\Platform;

use App\Domain\Tenancy\Audit\AuditActor;
use App\Domain\Tenancy\Audit\AuditLogger;
use App\Domain\Tenancy\Exceptions\BusinessRuleViolation;
use App\Domain\Tenancy\Models\PlatformAdminInvitation;
use App\Domain\Tenancy\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Amministratori della piattaforma dall'area /app/piattaforma/amministratori (12.8, ADR-0024).
 *
 * - **Elenco**: email, MFA, ultimo accesso e stato degli amministratori (non dei clienti).
 * - **Invito**: utente nuovo con password inutilizzabile e il permesso, senza membership (non diventa
 *   proprietario di nessun cliente), più un invito monouso di 72 ore come in 11.3. Email dal job
 *   SendPlatformAdminInvitation con soli ID, dopo il commit. Un'email già registrata dà USER_EMAIL_TAKEN,
 *   tranne un amministratore invitato, mai entrato e poi rimosso.
 * - **Reinvio e copia del link** solo finché l'amministratore non ha scelto la password.
 * - **Revoca**: vietato togliere il proprio permesso e l'ultimo amministratore attivo con MFA, con le
 *   righe degli amministratori bloccate perché due revoche contemporanee non svuotino l'area.
 * - **Audit** con soli ID, mai email. Il comando platform:admin resta per le emergenze.
 */
final class PlatformAdmins
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return list<array<string, mixed>> */
    public function all(User $viewer): array
    {
        $users = User::query()->where('is_platform_admin', true)->orderBy('email')->get();
        $latest = $this->latestInvitations(array_values(array_map(static fn (User $user): string => $user->id, $users->all())));

        return array_values(array_map(fn (User $user): array => $this->row($user, $latest[$user->id] ?? null, $viewer), $users->all()));
    }

    /**
     * Nuovo amministratore con invito; restituisce la riga dell'elenco.
     *
     * @return array<string, mixed>
     */
    public function invite(string $email, User $admin): array
    {
        $normalized = User::normalizeEmail($email);

        $user = DB::transaction(function () use ($normalized, $admin): User {
            $existing = User::query()->whereRaw('lower(email) = ?', [$normalized])->lockForUpdate()->first();

            if ($existing !== null && ! $this->canBeInvitedAgain($existing)) {
                throw BusinessRuleViolation::make(409, 'USER_EMAIL_TAKEN');
            }

            $user = $existing ?? new User;
            $user->forceFill([
                'email' => $existing === null ? $normalized : $existing->email,
                'password_hash' => base64_encode(random_bytes(64)),
                'is_platform_admin' => true,
            ])->save();

            $invitation = $this->issue($user, $admin);
            $this->audit->record('platform.admin_invited', 'platform_admin_invitation', $invitation->id, ['user_id' => $user->id], actor: AuditActor::user($admin->id));

            return $user;
        });

        return $this->row($user->refresh(), $this->latestInvitations([$user->id])[$user->id] ?? null, $admin);
    }

    /**
     * Reinvio: nuovo token e nuove 72 ore, finché l'amministratore non ha scelto la password.
     *
     * @return array<string, mixed>
     */
    public function resend(string $userId, User $admin): array
    {
        $user = DB::transaction(function () use ($userId, $admin): User {
            $user = $this->admin($userId);

            if (! $this->awaitsPassword($user)) {
                throw BusinessRuleViolation::make(409, 'ADMIN_ALREADY_ACTIVE');
            }

            $invitation = $this->issue($user, $admin);
            $this->audit->record('platform.admin_invitation_resent', 'platform_admin_invitation', $invitation->id, ['user_id' => $user->id], actor: AuditActor::user($admin->id));

            return $user;
        });

        return $this->row($user, $this->latestInvitations([$user->id])[$user->id] ?? null, $admin);
    }

    /** Link dell'invito aperto, solo dove le email non partono davvero; altrove la rotta non esiste. */
    public function link(string $userId, User $admin): string
    {
        if (! TenantInvitations::linkVisible()) {
            abort(404);
        }

        $user = $this->admin($userId);
        $invitation = $this->openInvitations($user->id, CarbonImmutable::now())->first()
            ?? throw BusinessRuleViolation::make(409, 'INVITATION_NOT_OPEN');

        $this->audit->record('platform.admin_invitation_link_copied', 'platform_admin_invitation', $invitation->id, actor: AuditActor::user($admin->id));

        return TenantInvitations::url((string) $invitation->token_encrypted);
    }

    /** Toglie il permesso (e l'invito aperto). */
    public function remove(string $userId, User $admin): void
    {
        DB::transaction(function () use ($userId, $admin): void {
            // Tutte le righe degli amministratori, in ordine: due revoche contemporanee si serializzano.
            $admins = User::query()->where('is_platform_admin', true)->orderBy('id')->lockForUpdate()->get();
            $target = $admins->firstWhere('id', $userId) ?? abort(404);

            if ($target->id === $admin->id) {
                throw BusinessRuleViolation::make(409, 'CANNOT_REMOVE_SELF');
            }

            $activeLeft = $admins->filter(fn (User $u): bool => $u->id !== $target->id && $u->hasMfaEnabled())->count();

            if ($activeLeft === 0) {
                throw BusinessRuleViolation::make(409, 'LAST_PLATFORM_ADMIN');
            }

            $now = CarbonImmutable::now();

            foreach ($this->openInvitations($target->id, $now) as $invitation) {
                $invitation->forceFill(['revoked_at' => $now, 'token_encrypted' => null])->save();
            }

            $target->forceFill(['is_platform_admin' => false])->save();
            $this->audit->record('platform.admin_removed', 'user', $target->id, actor: AuditActor::user($admin->id));
        });
    }

    /**
     * Accettazione dalla pagina /app/invito. null se il token non è di un invito di amministratore (lo
     * prova allora l'invito del gestore); false per ogni invito non utilizzabile (un unico esito).
     */
    public function accept(string $token, string $password): ?bool
    {
        return DB::transaction(function () use ($token, $password): ?bool {
            $invitation = PlatformAdminInvitation::query()->where('token_hash', TenantInvitations::hashToken($token))->lockForUpdate()->first();

            if ($invitation === null) {
                return null;
            }

            $now = CarbonImmutable::now();
            $user = User::query()->lockForUpdate()->find($invitation->user_id);

            if (! $invitation->isOpen($now) || $user === null || ! $user->is_platform_admin) {
                $reason = match (true) {
                    $invitation->accepted_at !== null => 'used',
                    $invitation->revoked_at !== null, $user === null || ! $user->is_platform_admin => 'revoked',
                    default => 'expired',
                };
                $invitation->forceFill(['token_encrypted' => null])->save();
                $this->audit->record('platform.admin_invitation_failed', 'platform_admin_invitation', $invitation->id, ['reason' => $reason], actor: AuditActor::anonymous());

                return false;
            }

            $invitation->forceFill(['accepted_at' => $now, 'token_encrypted' => null])->save();
            $user->forceFill(['password_hash' => $password, 'sessions_revoked_at' => $now])->save();
            $this->audit->record('platform.admin_invitation_accepted', 'platform_admin_invitation', $invitation->id, actor: AuditActor::user($user->id));

            return true;
        });
    }

    /** Token dell'invito ancora aperto, per l'email. */
    public function usableToken(string $invitationId, string $userId): ?string
    {
        $invitation = PlatformAdminInvitation::query()->where('user_id', $userId)->find($invitationId);
        $user = User::query()->find($userId);

        return $invitation !== null && $invitation->isOpen() && $user?->is_platform_admin === true ? $invitation->token_encrypted : null;
    }

    private function issue(User $user, User $admin): PlatformAdminInvitation
    {
        $now = CarbonImmutable::now();

        foreach ($this->openInvitations($user->id, $now) as $open) {
            $open->forceFill(['revoked_at' => $now, 'token_encrypted' => null])->save();
        }

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $invitation = new PlatformAdminInvitation;
        $invitation->forceFill([
            'user_id' => $user->id,
            'token_hash' => TenantInvitations::hashToken($token),
            'token_encrypted' => $token,
            'expires_at' => $now->addHours((int) config('platform.invitation_ttl_hours')),
            'created_by' => $admin->id,
        ])->save();

        SendPlatformAdminInvitation::dispatch($user->id, $invitation->id)->afterCommit();

        return $invitation;
    }

    private function admin(string $userId): User
    {
        $user = User::query()->where('is_platform_admin', true)->find($userId);

        return $user ?? abort(404);
    }

    /**
     * Un'email registrata si può invitare solo se è di un amministratore invitato, mai entrato e poi
     * rimosso: nessuna membership, nessun invito accettato, nessuna MFA.
     */
    private function canBeInvitedAgain(User $user): bool
    {
        if ($user->is_platform_admin || $user->hasMfaEnabled()) {
            return false;
        }

        $invitations = PlatformAdminInvitation::query()->where('user_id', $user->id);

        return $invitations->exists()
            && ! (clone $invitations)->whereNotNull('accepted_at')->exists()
            && ! DB::table('tenant_members')->where('user_id', $user->id)->exists();
    }

    /** Ancora senza password scelta: invitato, mai accettato. */
    private function awaitsPassword(User $user): bool
    {
        if ($user->hasMfaEnabled()) {
            return false;
        }

        $latest = $this->latestInvitations([$user->id])[$user->id] ?? null;

        return $latest !== null && $latest->accepted_at === null;
    }

    /**
     * @param  list<string>  $userIds
     * @return array<string, PlatformAdminInvitation>
     */
    private function latestInvitations(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $latest = [];

        foreach (PlatformAdminInvitation::query()->whereIn('user_id', $userIds)->orderBy('created_at')->orderBy('id')->get() as $invitation) {
            $latest[$invitation->user_id] = $invitation;
        }

        return $latest;
    }

    /** @return Collection<int, PlatformAdminInvitation> */
    private function openInvitations(string $userId, CarbonImmutable $now): Collection
    {
        return PlatformAdminInvitation::query()
            ->where('user_id', $userId)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', $now)
            ->lockForUpdate()
            ->get();
    }

    /** @return array<string, mixed> */
    private function row(User $user, ?PlatformAdminInvitation $latest, User $viewer): array
    {
        $now = CarbonImmutable::now();
        $status = match (true) {
            $user->hasMfaEnabled() => 'ACTIVE',
            $latest !== null && $latest->accepted_at === null && $latest->isOpen($now) => 'INVITED',
            $latest !== null && $latest->accepted_at === null => 'INVITE_EXPIRED',
            default => 'PASSWORD_SET',
        };

        return [
            'id' => $user->id,
            'email' => $user->email,
            'mfa_enabled' => $user->hasMfaEnabled(),
            'last_login_at' => $user->last_login_at?->utc()->toIso8601ZuluString(),
            'status' => $status,
            'invitation_expires_at' => $latest !== null && $status === 'INVITED' ? $latest->expires_at->utc()->toIso8601ZuluString() : null,
            'is_self' => $user->id === $viewer->id,
        ];
    }
}
