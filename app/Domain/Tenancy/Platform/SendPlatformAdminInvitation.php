<?php

namespace App\Domain\Tenancy\Platform;

use App\Domain\Communications\TransactionalEmail;
use App\Domain\Communications\TransactionalMailer;
use App\Domain\Tenancy\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Email dell'invito di un amministratore della piattaforma (12.8, ADR-0024). Non passa dall'outbox, che è
 * per tenant (02): l'amministratore non appartiene a nessun tenant. Stessa garanzia dell'outbox: nel
 * payload solo gli ID, il token si legge cifrato da platform_admin_invitations e va nel frammento del link
 * (`/app/invito#token=`). Invito accettato, annullato, scaduto o sostituito, o permesso tolto: niente email.
 * I tentativi ripetuti usano la stessa chiave di idempotenza del mailer.
 */
final class SendPlatformAdminInvitation implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public readonly string $userId, public readonly string $invitationId) {}

    public function handle(PlatformAdmins $admins, TransactionalMailer $mailer): void
    {
        $user = User::query()->find($this->userId);
        $token = $user === null ? null : $admins->usableToken($this->invitationId, $user->id);

        if ($user === null || $token === null) {
            return;
        }

        $replace = ['hours' => (string) config('platform.invitation_ttl_hours'), 'app' => (string) config('app.name')];

        /** @var list<string> $lines */
        $lines = array_values((array) __('emails.platform_admin_invitation.lines', $replace, 'it'));

        $mailer->send(new TransactionalEmail(
            to: $user->email,
            locale: 'it',
            subject: (string) __('emails.platform_admin_invitation.subject', $replace, 'it'),
            greeting: (string) __('emails.account.greeting', [], 'it'),
            lines: $lines,
            link: TenantInvitations::url($token),
            signature: (string) __('emails.account.signature', ['app' => config('app.name')], 'it'),
            category: 'platform.admin_invitation',
            idempotencyKey: 'platform-admin-invitation:'.$this->invitationId,
        ));
    }
}
