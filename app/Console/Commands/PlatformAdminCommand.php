<?php

namespace App\Console\Commands;

use App\Domain\Tenancy\Platform\PlatformAdminService;
use Illuminate\Console\Command;

/**
 * Amministratori della piattaforma (11.1, ADR-0023): dà o toglie il permesso `is_platform_admin`, che apre
 * l'area /app/piattaforma (clienti, inviti, DPA). Non dà accesso ai dati dei tenant: per quello esiste
 * l'accesso di supporto (support:operator, support:open). Audit con l'ID dell'utente, mai l'email.
 */
final class PlatformAdminCommand extends Command
{
    protected $signature = 'platform:admin
        {email : Email dell\'utente}
        {--remove : Toglie il permesso invece di darlo}';

    protected $description = 'Dà (o toglie) a un utente il permesso di amministratore della piattaforma';

    public function handle(PlatformAdminService $admins): int
    {
        $user = $admins->findUser((string) $this->argument('email'));

        if ($user === null) {
            $this->error(__('tenancy.platform.unknown_user'));

            return self::FAILURE;
        }

        $remove = (bool) $this->option('remove');
        $changed = $admins->setAdmin($user, ! $remove);

        $this->info(__(match (true) {
            ! $changed => 'tenancy.platform.unchanged',
            $remove => 'tenancy.platform.admin_removed',
            default => 'tenancy.platform.admin_added',
        }, ['id' => $user->id]));

        if (! $remove && ! $user->hasMfaEnabled()) {
            $this->warn(__('tenancy.platform.mfa_notice'));
        }

        return self::SUCCESS;
    }
}
