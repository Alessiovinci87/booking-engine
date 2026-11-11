<?php

use App\Domain\Privacy\RetentionDatabase;
use App\Domain\Tenancy\Models\User;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\ConnectionInterface;
use PragmaRX\Google2FA\Google2FA;

/*
 * Area della piattaforma (M11, ADR-0023): amministratori e voci di audit senza tenant.
 */

/** Amministratore della piattaforma senza membership, con password nota e (di norma) MFA attiva. */
function platformAdmin(bool $mfa = true): User
{
    $user = User::query()->findOrFail(createUserRow());
    $user->forceFill(['password_hash' => app(Hasher::class)->make(TEST_PANEL_PASSWORD), 'is_platform_admin' => true]);

    if ($mfa) {
        $user->forceFill(['mfa_secret_encrypted' => app(Google2FA::class)->generateSecretKey(32), 'mfa_enabled_at' => now()]);
    }

    $user->save();

    return $user->refresh();
}

/** Voci di audit della piattaforma (senza tenant): app_runtime non le legge, solo il ruolo di conservazione. */
function platformAudit(string $action): array
{
    return app(RetentionDatabase::class)->run(null, fn (ConnectionInterface $db) => $db->table('audit_log')->whereNull('tenant_id')->where('action', $action)->get()->all());
}
