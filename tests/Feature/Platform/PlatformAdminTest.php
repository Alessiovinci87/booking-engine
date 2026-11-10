<?php

use App\Domain\Tenancy\Models\AuditLog;
use App\Domain\Tenancy\Models\User;
use Illuminate\Support\Facades\DB;

/*
 * 11.1 — Area della piattaforma (ADR-0023 punto 1): permesso `is_platform_admin` distinto da
 * `is_platform_operator`, assegnato solo da `platform:admin`; area visibile solo agli amministratori
 * (404 per chiunque altro, anche proprietari e operatori di supporto), con MFA verificata; audit senza
 * email; la sessione dice alla SPA se l'utente è amministratore e se ha un tenant.
 */

it('platform:admin dà e toglie il permesso, con audit senza email; ripetere non cambia nulla', function () {
    $owner = panelUser();
    $email = $owner['user']->email;

    $this->artisan('platform:admin', ['email' => strtoupper($email)])->assertSuccessful();
    expect($owner['user']->refresh()->is_platform_admin)->toBeTrue()
        ->and($owner['user']->is_platform_operator)->toBeFalse();

    // Seconda volta: nessuna modifica e nessuna nuova voce di audit.
    $this->artisan('platform:admin', ['email' => $email])->assertSuccessful();

    $this->artisan('platform:admin', ['email' => $email, '--remove' => true])->assertSuccessful();
    expect($owner['user']->refresh()->is_platform_admin)->toBeFalse();

    $added = platformAudit('platform.admin_added');
    $removed = platformAudit('platform.admin_removed');
    expect($added)->toHaveCount(1)->and($removed)->toHaveCount(1)
        ->and($added[0]->subject_id)->toBe($owner['user']->id)
        ->and($added[0]->actor_type)->toBe('SYSTEM')
        ->and(json_encode([$added, $removed]))->not->toContain($email);
});

it('platform:admin con un\'email sconosciuta fallisce; senza MFA avvisa', function () {
    $this->artisan('platform:admin', ['email' => 'nessuno@example.test'])->assertFailed();

    $user = User::query()->findOrFail(createUserRow('senza-mfa@example.test'));
    $this->artisan('platform:admin', ['email' => 'senza-mfa@example.test'])
        ->expectsOutputToContain('MFA')
        ->assertSuccessful();
    expect($user->refresh()->is_platform_admin)->toBeTrue();
});

it('l\'area risponde solo all\'amministratore con MFA verificata', function () {
    $admin = platformAdmin();
    actingAsPanelUser($this, $admin);

    panelGet($this, '/api/v1/admin/platform/session')
        ->assertOk()
        ->assertExactJson(['user' => ['id' => $admin->id, 'email' => $admin->email], 'has_tenant' => false, 'invitation_link_visible' => true]);
});

it('l\'area è 404 per proprietari, operatori di supporto e utenti senza permesso', function (string $who) {
    $user = match ($who) {
        'proprietario' => panelUser()['user'],
        'operatore' => tap(panelUser()['user'], fn (User $u) => $u->forceFill(['is_platform_operator' => true])->save()),
        'utente' => tap(platformAdmin(), fn (User $u) => $u->forceFill(['is_platform_admin' => false])->save()),
    };
    actingAsPanelUser($this, $user);

    panelGet($this, '/api/v1/admin/platform/session')->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
})->with(['proprietario', 'operatore', 'utente']);

it('senza sessione 401; senza MFA verificata 401 MFA_REQUIRED, anche per l\'amministratore', function () {
    panelGet($this, '/api/v1/admin/platform/session')->assertUnauthorized();

    actingAsPanelUser($this, platformAdmin(), mfaVerified: false);
    panelGet($this, '/api/v1/admin/platform/session')->assertUnauthorized()->assertJsonPath('error.code', 'MFA_REQUIRED');
});

it('il permesso non apre il pannello di un tenant: senza membership /admin/me è 404', function () {
    actingAsPanelUser($this, platformAdmin());

    panelGet($this, '/api/v1/admin/me')->assertNotFound();
});

it('un proprietario amministratore vede il suo pannello e l\'area; la sessione lo dice alla SPA', function () {
    $owner = panelUser();
    $owner['user']->forceFill(['is_platform_admin' => true])->save();
    actingAsPanelUser($this, $owner['user']->refresh());

    panelGet($this, '/api/v1/admin/me')->assertOk();
    panelGet($this, '/api/v1/admin/platform/session')->assertOk()->assertJsonPath('has_tenant', true);
    panelGet($this, '/api/v1/admin/auth/session')
        ->assertOk()
        ->assertJson(['platform_admin' => true, 'has_tenant' => true]);
});

it('la sessione di un utente qualunque riporta platform_admin false', function () {
    signedInOwner($this);

    panelGet($this, '/api/v1/admin/auth/session')->assertOk()->assertJson(['platform_admin' => false, 'has_tenant' => true]);
});

it('il permesso dell\'amministratore non è quello dell\'operatore: niente accessi di supporto', function () {
    $owner = panelUser();
    $admin = platformAdmin();

    $this->artisan('support:open', [
        'tenant' => inTenant($owner['tenant'], fn () => DB::table('tenants')->value('slug')),
        '--operator' => $admin->email,
        '--reason' => 'Verifica segnalazione sul calendario',
    ])->assertFailed();

    expect(inTenant($owner['tenant'], fn () => AuditLog::query()->where('action', 'support.opened')->count()))->toBe(0);
});
