<?php

namespace App\Domain\Tenancy\Outbox;

use App\Domain\Communications\TransactionalEmail;
use App\Domain\Communications\TransactionalMailer;
use App\Domain\Tenancy\Models\OutboxMessage;
use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\Models\UserPasswordReset;
use App\Domain\Tenancy\Platform\TenantInvitations;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Email dell'account del gestore (6.11, ADR-0016), in italiano come il pannello:
 *
 * - `account.password_reset`: link monouso per la nuova password. Il token non è nel payload: si legge
 *   cifrato da `user_password_resets` e va nel frammento dell'indirizzo (`#token=`), che il browser non
 *   invia al server, quindi non finisce nei log né nel Referer. Link usato, scaduto o sostituito: niente
 *   email.
 * - `account.password_changed`: avviso dopo un cambio o una reimpostazione della password.
 * - `account.invitation` (11.3, ADR-0023): invito del gestore, link monouso di 72 ore nel frammento
 *   (`/app/invito#token=`) letto cifrato da `tenant_invitations` nel contesto del tenant. Invito accettato,
 *   annullato, scaduto o sostituito: niente email.
 */
final class SendAccountEmail implements OutboxHandler
{
    public function __construct(
        private readonly TransactionalMailer $mailer,
        private readonly TenantInvitations $invitations,
    ) {}

    public function handle(OutboxMessage $message): void
    {
        $user = User::query()->find($message->payloadId('user_id'));

        if ($user === null) {
            return;
        }

        $base = rtrim((string) config('app.url'), '/');
        $replace = [];

        if ($message->type === 'account.password_reset') {
            $reset = UserPasswordReset::query()
                ->where('user_id', $user->id)
                ->find($message->payloadId('password_reset_id'));

            if ($reset === null || ! $reset->isUsable()) {
                return;
            }

            $link = $base.'/app/reimposta-password#token='.$reset->token_encrypted;
        } elseif ($message->type === 'account.invitation') {
            $invitationId = $message->payloadId('invitation_id');
            $token = $invitationId === null ? null : $this->invitations->usableToken($invitationId, $user->id);

            if ($token === null) {
                return;
            }

            $link = TenantInvitations::url($token);
            $replace['tenant'] = (string) DB::table('tenants')->value('name');
            $replace['hours'] = (string) config('platform.invitation_ttl_hours');
        } else {
            $replace['changed_at'] = CarbonImmutable::parse($message->created_at)->utc()->format('d/m/Y H:i');
            $link = $base.'/app/password-dimenticata';
        }

        $key = 'emails.'.str_replace('.', '_', $message->type);

        /** @var list<string> $lines */
        $lines = array_values((array) __($key.'.lines', $replace, 'it'));

        $this->mailer->send(new TransactionalEmail(
            to: $user->email,
            locale: 'it',
            subject: (string) __($key.'.subject', $replace, 'it'),
            greeting: (string) __('emails.account.greeting', [], 'it'),
            lines: $lines,
            link: $link,
            signature: (string) __('emails.account.signature', ['app' => config('app.name')], 'it'),
            category: $message->type,
            idempotencyKey: 'outbox:'.$message->id,
        ));
    }
}
