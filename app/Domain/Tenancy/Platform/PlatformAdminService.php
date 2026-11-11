<?php

namespace App\Domain\Tenancy\Platform;

use App\Domain\Tenancy\Audit\AuditActor;
use App\Domain\Tenancy\Audit\AuditLogger;
use App\Domain\Tenancy\Models\User;

/**
 * Amministratori della piattaforma (11.1, ADR-0023 punto 1): il permesso apre l'area /app/piattaforma
 * (clienti, inviti, DPA) e nient'altro. È indipendente da `is_platform_operator` (accesso di supporto):
 * chi attiva clienti non ottiene per questo l'accesso ai loro dati, e viceversa. Un amministratore può
 * essere anche proprietario del suo tenant; il permesso non gli dà nulla in più nel pannello del tenant.
 *
 * Audit senza tenant e senza email, come per gli operatori di supporto.
 */
final class PlatformAdminService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function findUser(string $email): ?User
    {
        return User::query()->whereRaw('lower(email) = ?', [User::normalizeEmail($email)])->first();
    }

    /** Dà o toglie il permesso; false se non cambia nulla (nessuna voce di audit). */
    public function setAdmin(User $user, bool $admin): bool
    {
        if ($user->is_platform_admin === $admin) {
            return false;
        }

        $user->forceFill(['is_platform_admin' => $admin])->save();
        $this->audit->record($admin ? 'platform.admin_added' : 'platform.admin_removed', 'user', $user->id, actor: AuditActor::system());

        return true;
    }
}
