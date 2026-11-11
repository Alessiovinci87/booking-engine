<?php

use App\Domain\Reservations\Outbox\ReservationEmail;
use App\Domain\Tenancy\Exceptions\BusinessRuleViolation;
use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\Platform\PlatformAdmins;
use App\Domain\Tenancy\Platform\SendPlatformAdminInvitation;
use App\Domain\Tenancy\Platform\TenantInvitations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/*
 * 12.8 — Amministratori della piattaforma (ADR-0024): elenco con MFA e ultimo accesso; nuovo
 * amministratore con invito monouso di 72 ore (solo hash nel database, email da un job con soli ID, stessa
 * pagina di accettazione degli inviti di M11); reinvio e copia del link solo finché non ha scelto la
 * password; revoca con ri-autenticazione, mai il proprio permesso né l'ultimo amministratore attivo; nessuna
 * membership e nessun accesso ai dati dei clienti; audit senza email.
 */

const ADMIN_INVITED_PASSWORD = 'password-scelta-dall-amministratore-2027';

beforeEach(function () {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);
    Carbon::setTestNow('2027-06-03 09:00:00');
    Queue::fake([SendPlatformAdminInvitation::class]);
});

afterEach(fn () => Carbon::setTestNow());

function adminDelete(object $test, string $userId): TestResponse
{
    return panelPost($test, '/api/v1/admin/platform/admins/'.$userId.'/revoke');
}

/** Cambio di utente nello stesso test: sessione nuova. */
function switchAdmin(object $test, User $user, bool $passwordConfirmed = true): void
{
    app('auth')->forgetGuards();
    $test->flushSession();
    actingAsPanelUser($test, $user, passwordConfirmed: $passwordConfirmed);
}

function lastAdminInvitationToken(string $userId): string
{
    $encrypted = DB::table('platform_admin_invitations')->where('user_id', $userId)->orderByDesc('created_at')->orderByDesc('id')->value('token_encrypted');

    return Crypt::decryptString((string) $encrypted);
}

/** Amministratore che invita: restituisce l'invitante e l'utente invitato. */
function invitedAdmin(object $test, string $email = 'nuovo.admin@example.test'): array
{
    $admin = platformAdmin();
    actingAsPanelUser($test, $admin, passwordConfirmed: true);
    panelPost($test, '/api/v1/admin/platform/admins', ['email' => $email])->assertCreated();

    return ['admin' => $admin, 'invited' => User::query()->where('email', $email)->firstOrFail()];
}

it('nuovo amministratore: permesso senza membership, invito di 72 ore con solo l\'hash, job con soli ID', function () {
    ['admin' => $admin, 'invited' => $invited] = invitedAdmin($this);

    expect($invited->is_platform_admin)->toBeTrue()
        ->and($invited->hasMfaEnabled())->toBeFalse()
        ->and(DB::table('tenant_members')->where('user_id', $invited->id)->exists())->toBeFalse();

    $row = DB::table('platform_admin_invitations')->where('user_id', $invited->id)->first();
    $token = lastAdminInvitationToken($invited->id);
    expect($row->token_hash)->toBe(TenantInvitations::hashToken($token))
        ->and($row->token_encrypted)->not->toContain($token)
        ->and($row->created_by)->toBe($admin->id)
        ->and(Carbon::parse($row->expires_at)->equalTo(now()->addHours(72)))->toBeTrue();

    Queue::assertPushed(SendPlatformAdminInvitation::class, fn (SendPlatformAdminInvitation $job) => $job->userId === $invited->id && $job->invitationId === $row->id);

    // L'email: link nel frammento, invito ancora aperto.
    Mail::fake();
    app()->call([new SendPlatformAdminInvitation($invited->id, $row->id), 'handle']);
    Mail::assertSent(ReservationEmail::class, fn ($mail) => $mail->hasTo('nuovo.admin@example.test') && $mail->link === url('/app/invito#token='.$token));

    $audit = platformAudit('platform.admin_invited');
    expect($audit)->toHaveCount(1)
        ->and($audit[0]->actor_id)->toBe($admin->id)
        ->and(json_encode($audit[0]->changes))->not->toContain('nuovo.admin@');

    $list = collect(panelGet($this, '/api/v1/admin/platform/admins')->assertOk()->json('data'));
    expect($list->firstWhere('id', $invited->id))->toMatchArray([
        'email' => 'nuovo.admin@example.test',
        'mfa_enabled' => false,
        'last_login_at' => null,
        'status' => 'INVITED',
        'invitation_expires_at' => '2027-06-06T09:00:00Z',
        'is_self' => false,
    ])->and($list->firstWhere('id', $admin->id))->toMatchArray(['status' => 'ACTIVE', 'is_self' => true]);
});

it('accettazione dalla stessa pagina degli inviti: password con PasswordPolicy, poi login e MFA obbligatoria', function () {
    ['invited' => $invited] = invitedAdmin($this);
    $token = lastAdminInvitationToken($invited->id);
    app('auth')->forgetGuards();
    $this->flushSession();

    $accept = fn (string $password) => panelPost($this, '/api/v1/admin/auth/invitation/accept', ['token' => $token, 'password' => $password, 'password_confirmation' => $password]);
    $accept('corta')->assertStatus(400);
    $accept(ADMIN_INVITED_PASSWORD)->assertNoContent();
    $this->assertGuest('web');

    expect(password_verify(ADMIN_INVITED_PASSWORD, (string) $invited->refresh()->password_hash))->toBeTrue()
        ->and(DB::table('platform_admin_invitations')->where('user_id', $invited->id)->value('token_encrypted'))->toBeNull()
        ->and(platformAudit('platform.admin_invitation_accepted'))->toHaveCount(1);

    // Una seconda volta: lo stesso esito di un token sconosciuto.
    $accept(ADMIN_INVITED_PASSWORD)->assertStatus(422)->assertJsonPath('error.code', 'INVITATION_INVALID');

    // Senza MFA l'area non si apre.
    app('auth')->forgetGuards();
    $this->flushSession();
    actingAsPanelUser($this, $invited->refresh(), mfaVerified: false);
    panelGet($this, '/api/v1/admin/platform/clients')->assertUnauthorized();
});

it('l\'invito scade dopo 72 ore; reinvio con un nuovo token; dopo la password niente reinvio', function () {
    ['invited' => $invited] = invitedAdmin($this);
    $first = lastAdminInvitationToken($invited->id);

    Carbon::setTestNow(now()->addHours(73));
    switchAdmin($this, platformAdmin());
    expect(collect(panelGet($this, '/api/v1/admin/platform/admins')->json('data'))->firstWhere('id', $invited->id)['status'])->toBe('INVITE_EXPIRED');

    panelPost($this, '/api/v1/admin/platform/admins/'.$invited->id.'/invitation')->assertOk()->assertJsonPath('data.status', 'INVITED');
    $second = lastAdminInvitationToken($invited->id);
    expect($second)->not->toBe($first)
        ->and(platformAudit('platform.admin_invitation_resent'))->toHaveCount(1);

    panelPost($this, '/api/v1/admin/auth/invitation/accept', ['token' => $first, 'password' => ADMIN_INVITED_PASSWORD, 'password_confirmation' => ADMIN_INVITED_PASSWORD])->assertStatus(422);
    panelPost($this, '/api/v1/admin/auth/invitation/accept', ['token' => $second, 'password' => ADMIN_INVITED_PASSWORD, 'password_confirmation' => ADMIN_INVITED_PASSWORD])->assertNoContent();

    switchAdmin($this, platformAdmin());
    panelPost($this, '/api/v1/admin/platform/admins/'.$invited->id.'/invitation')->assertStatus(409)->assertJsonPath('error.code', 'ADMIN_ALREADY_ACTIVE');
    expect(collect(panelGet($this, '/api/v1/admin/platform/admins')->json('data'))->firstWhere('id', $invited->id)['status'])->toBe('PASSWORD_SET');
});

it('email già registrata: 409, tranne un amministratore invitato, mai entrato e poi rimosso', function () {
    $owner = User::query()->findOrFail(createUserRow('gestore@example.test'));
    $admin = platformAdmin();
    actingAsPanelUser($this, $admin, passwordConfirmed: true);

    panelPost($this, '/api/v1/admin/platform/admins', ['email' => 'Gestore@Example.test'])->assertStatus(409)->assertJsonPath('error.code', 'USER_EMAIL_TAKEN');
    panelPost($this, '/api/v1/admin/platform/admins', ['email' => $admin->email])->assertStatus(409);
    expect($owner->refresh()->is_platform_admin)->toBeFalse();

    panelPost($this, '/api/v1/admin/platform/admins', ['email' => 'ripreso@example.test'])->assertCreated();
    $invited = User::query()->where('email', 'ripreso@example.test')->firstOrFail();
    adminDelete($this, $invited->id)->assertNoContent();
    expect($invited->refresh()->is_platform_admin)->toBeFalse()
        ->and(DB::table('platform_admin_invitations')->where('user_id', $invited->id)->whereNull('revoked_at')->exists())->toBeFalse();

    panelPost($this, '/api/v1/admin/platform/admins', ['email' => 'ripreso@example.test'])->assertCreated()->assertJsonPath('data.status', 'INVITED');
    expect(User::query()->where('email', 'ripreso@example.test')->count())->toBe(1);
});

it('revoca: mai il proprio permesso; gli altri sì, con ri-autenticazione e audit senza email', function () {
    $admin = platformAdmin();
    $other = platformAdmin();
    $pending = platformAdmin(mfa: false);
    actingAsPanelUser($this, $admin, passwordConfirmed: true);

    adminDelete($this, $admin->id)->assertStatus(409)->assertJsonPath('error.code', 'CANNOT_REMOVE_SELF');
    adminDelete($this, $other->id)->assertNoContent();
    adminDelete($this, $pending->id)->assertNoContent();
    adminDelete($this, $pending->id)->assertNotFound();

    expect($other->refresh()->is_platform_admin)->toBeFalse()
        ->and($pending->refresh()->is_platform_admin)->toBeFalse()
        ->and($admin->refresh()->is_platform_admin)->toBeTrue();

    $audit = platformAudit('platform.admin_removed');
    expect($audit)->toHaveCount(2)
        ->and($audit[0]->actor_id)->toBe($admin->id)
        ->and(json_encode($audit))->not->toContain('@example.test');

    // L'amministratore rimosso non entra più nell'area.
    switchAdmin($this, $other);
    panelGet($this, '/api/v1/admin/platform/admins')->assertNotFound();

    // Senza password confermata: ri-autenticazione richiesta.
    $third = platformAdmin();
    switchAdmin($this, $admin, passwordConfirmed: false);
    adminDelete($this, $third->id)->assertStatus(403)->assertJsonPath('error.code', 'REAUTH_REQUIRED');
});

it('servizio: LAST_PLATFORM_ADMIN quando resterebbero solo amministratori senza MFA', function () {
    $last = platformAdmin();
    $pending = platformAdmin(mfa: false);

    expect(fn () => app(PlatformAdmins::class)->remove($last->id, $pending))
        ->toThrow(BusinessRuleViolation::class, 'LAST_PLATFORM_ADMIN');
    expect($last->refresh()->is_platform_admin)->toBeTrue();
});

it('revoche incrociate: la seconda trova le righe già cambiate e l\'area non resta senza amministratori', function () {
    $a = platformAdmin();
    $b = platformAdmin();
    $service = app(PlatformAdmins::class);

    // A e B partono insieme (entrambi già oltre il middleware); il blocco delle righe le mette in fila.
    $service->remove($b->id, $a);
    expect(fn () => $service->remove($a->id, $b))
        ->toThrow(BusinessRuleViolation::class, 'LAST_PLATFORM_ADMIN');
    expect($a->refresh()->is_platform_admin)->toBeTrue()
        ->and(User::query()->where('is_platform_admin', true)->count())->toBe(1);
});

it('copia del link solo fuori dalla produzione, con ri-autenticazione e audit; mai dopo la password', function () {
    ['invited' => $invited] = invitedAdmin($this);
    $token = lastAdminInvitationToken($invited->id);

    panelGet($this, '/api/v1/admin/platform/admins/'.$invited->id.'/invitation/link')->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('url', url('/app/invito#token='.$token));
    expect(platformAudit('platform.admin_invitation_link_copied'))->toHaveCount(1);

    config(['platform.invitation_link_visible' => false]);
    panelGet($this, '/api/v1/admin/platform/admins/'.$invited->id.'/invitation/link')->assertNotFound();
});

it('isolamento: un gestore non vede l\'area; l\'amministratore invitato non vede i dati dei clienti', function () {
    signedInOwner($this);
    panelGet($this, '/api/v1/admin/platform/admins')->assertNotFound();
    panelPost($this, '/api/v1/admin/platform/admins', ['email' => 'intruso@example.test'])->assertNotFound();
    expect(User::query()->where('email', 'intruso@example.test')->exists())->toBeFalse();

    // L'amministratore non ha tenant: le rotte del pannello del tenant non rispondono.
    $admin = platformAdmin();
    switchAdmin($this, $admin);
    panelGet($this, '/api/v1/admin/reservations')->assertNotFound();
    panelGet($this, '/api/v1/admin/properties')->assertNotFound();
    expect(DB::table('tenant_members')->where('user_id', $admin->id)->exists())->toBeFalse();
});

it('ultimo accesso: aggiornato quando il login si completa con la MFA', function () {
    $admin = platformAdmin();
    expect($admin->last_login_at)->toBeNull();

    $secret = (string) $admin->mfa_secret_encrypted;
    actingAsPanelUser($this, $admin, mfaVerified: false);
    panelPost($this, '/api/v1/admin/auth/mfa/verify', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertOk();

    expect($admin->refresh()->last_login_at?->toIso8601ZuluString())->toBe('2027-06-03T09:00:00Z');
});
