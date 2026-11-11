<?php

use App\Domain\Reservations\Outbox\ReservationEmail;
use App\Domain\Tenancy\Models\AuditLog;
use App\Domain\Tenancy\Models\OutboxMessage;
use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\Outbox\SendAccountEmail;
use App\Domain\Tenancy\Platform\TenantInvitations;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/*
 * 11.3 — Invito del gestore (ADR-0023 punto 4): link monouso di 72 ore nel frammento, solo hash nel
 * database; accettazione con PasswordPolicy che non apre la sessione (poi login e configurazione della
 * MFA); reinvio e annullamento solo finché il gestore non ha scelto la password; copia del link solo fuori
 * dalla produzione, con ri-autenticazione e audit; stato del gestore nell'elenco; isolamento tra tenant.
 */

const INVITED_PASSWORD = 'password-scelta-dal-gestore-2027';

beforeEach(function () {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);
    Carbon::setTestNow('2027-05-20 09:00:00');
});

afterEach(fn () => Carbon::setTestNow());

/** Nuovo cliente creato dall'amministratore: restituisce slug, tenant e gestore. */
function invitedClient(object $test, string $slug = 'casa-invito', string $email = 'invitato@example.test'): array
{
    $admin = platformAdmin();
    actingAsPanelUser($test, $admin, passwordConfirmed: true);
    panelPost($test, '/api/v1/admin/platform/clients', ['name' => 'Casa Invito', 'owner_email' => $email, 'slug' => $slug])->assertCreated();

    return [
        'admin' => $admin,
        'slug' => $slug,
        'tenant' => DB::selectOne('select app_tenant_by_slug(?) as id', [$slug])->id,
        'owner' => User::query()->where('email', $email)->firstOrFail(),
    ];
}

/** Token in chiaro dell'ultimo invito (nel database solo cifrato e come hash). */
function lastInvitationToken(string $tenantId): string
{
    $encrypted = inTenant($tenantId, fn () => DB::table('tenant_invitations')->orderByDesc('created_at')->orderByDesc('id')->value('token_encrypted'));

    return Crypt::decryptString((string) $encrypted);
}

function acceptInvitation(object $test, string $token, string $password = INVITED_PASSWORD, string $ip = '10.2.0.1'): TestResponse
{
    $test->withServerVariables(['REMOTE_ADDR' => $ip]);

    return panelPost($test, '/api/v1/admin/auth/invitation/accept', ['token' => $token, 'password' => $password, 'password_confirmation' => $password]);
}

function invitationOutbox(string $tenantId): Collection
{
    return inTenant($tenantId, fn () => OutboxMessage::query()->where('type', 'account.invitation')->orderBy('created_at')->get());
}

function invitationAudit(string $tenantId, string $action): Collection
{
    return inTenant($tenantId, fn () => AuditLog::query()->where('action', $action)->get());
}

/** Cambio di utente nello stesso test: sessione nuova, senza dati della precedente. */
function asPlatformUser(object $test, User $user, bool $passwordConfirmed = true): void
{
    app('auth')->forgetGuards();
    $test->flushSession();
    actingAsPanelUser($test, $user, passwordConfirmed: $passwordConfirmed);
}

function ownerStatusOf(object $test, string $slug): string
{
    return (string) panelGet($test, '/api/v1/admin/platform/clients/'.$slug)->assertOk()->json('data.owner.status');
}

it('il nuovo cliente riceve l\'invito: hash nel database, 72 ore, email con il link nel frammento', function () {
    $c = invitedClient($this);
    $token = lastInvitationToken($c['tenant']);
    $row = inTenant($c['tenant'], fn () => DB::table('tenant_invitations')->first());

    expect($row->token_hash)->toBe(TenantInvitations::hashToken($token))
        ->and($row->token_encrypted)->not->toContain($token)
        ->and($row->user_id)->toBe($c['owner']->id)
        ->and($row->created_by)->toBe($c['admin']->id)
        ->and(Carbon::parse($row->expires_at)->equalTo(now()->addHours(72)))->toBeTrue();

    $messages = invitationOutbox($c['tenant']);
    expect($messages)->toHaveCount(1)
        ->and($messages[0]->payload)->toBe(['user_id' => $c['owner']->id, 'invitation_id' => $row->id]);

    Mail::fake();
    inTenant($c['tenant'], fn () => app(SendAccountEmail::class)->handle($messages[0]));
    Mail::assertSent(ReservationEmail::class, fn ($mail) => $mail->hasTo('invitato@example.test')
        && $mail->subjectLine === 'Il tuo accesso al pannello di Casa Invito'
        && $mail->link === url('/app/invito#token='.$token));

    $audit = invitationAudit($c['tenant'], 'tenant.invitation_sent');
    expect($audit)->toHaveCount(1)
        ->and($audit[0]->actor_id)->toBe($c['admin']->id)
        ->and(json_encode($audit[0]->changes))->not->toContain('invitato@');

    $client = panelGet($this, '/api/v1/admin/platform/clients/casa-invito')->json('data');
    expect($client['owner']['status'])->toBe('INVITED')
        ->and($client['owner']['invitation_expires_at'])->toBe('2027-05-23T09:00:00Z');
});

it('accettazione: password con PasswordPolicy, nessuna sessione, poi login e MFA da configurare', function () {
    $c = invitedClient($this);
    $token = lastInvitationToken($c['tenant']);
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->app['auth']->guard('web')->logout();

    acceptInvitation($this, $token, 'corta')->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    acceptInvitation($this, $token)->assertNoContent();
    $this->assertGuest('web');

    $owner = $c['owner']->refresh();
    $row = inTenant($c['tenant'], fn () => DB::table('tenant_invitations')->first());
    expect(app(Hasher::class)->check(INVITED_PASSWORD, $owner->password_hash))->toBeTrue()
        ->and($owner->sessions_revoked_at)->not->toBeNull()
        ->and($row->accepted_at)->not->toBeNull()
        ->and($row->token_encrypted)->toBeNull()
        ->and(invitationAudit($c['tenant'], 'tenant.invitation_accepted'))->toHaveCount(1);

    // Il link non vale una seconda volta.
    acceptInvitation($this, $token, 'unaltra-password-molto-lunga')->assertStatus(422)->assertJsonPath('error.code', 'INVITATION_INVALID');
    expect(invitationAudit($c['tenant'], 'tenant.invitation_failed')->first()?->changes)->toBe(['reason' => 'used']);

    // Accesso con la nuova password: il pannello impone la configurazione della MFA.
    Carbon::setTestNow(now()->addSeconds(5));
    panelPost($this, '/api/v1/admin/auth/login', ['email' => 'invitato@example.test', 'password' => INVITED_PASSWORD])
        ->assertOk()->assertJson(['mfa_setup_required' => true]);
    panelGet($this, '/api/v1/admin/me')->assertUnauthorized()->assertJsonPath('error.code', 'MFA_SETUP_REQUIRED');

    asPlatformUser($this, $c['admin'], passwordConfirmed: false);
    expect(ownerStatusOf($this, 'casa-invito'))->toBe('PASSWORD_SET');

    $owner->forceFill(['mfa_secret_encrypted' => 'JBSWY3DPEHPK3PXP', 'mfa_enabled_at' => now()])->save();
    expect(ownerStatusOf($this, 'casa-invito'))->toBe('ACTIVE');
});

it('accettazione: token sconosciuto o scaduto dopo 72 ore rifiutato, e l\'email non parte più', function () {
    $c = invitedClient($this);
    $token = lastInvitationToken($c['tenant']);
    $message = invitationOutbox($c['tenant'])->first();

    acceptInvitation($this, 'token-inventato')->assertStatus(422)->assertJsonPath('error.code', 'INVITATION_INVALID');

    Carbon::setTestNow(now()->addHours(72));
    asPlatformUser($this, $c['admin']);
    expect(ownerStatusOf($this, 'casa-invito'))->toBe('INVITE_EXPIRED');

    acceptInvitation($this, $token)->assertStatus(422)->assertJsonPath('error.code', 'INVITATION_INVALID');
    expect(app(Hasher::class)->check(INVITED_PASSWORD, $c['owner']->refresh()->password_hash))->toBeFalse()
        ->and(invitationAudit($c['tenant'], 'tenant.invitation_failed')->first()?->changes)->toBe(['reason' => 'expired']);

    Mail::fake();
    inTenant($c['tenant'], fn () => app(SendAccountEmail::class)->handle($message));
    Mail::assertNothingSent();
});

it('reinvio: il link precedente non vale più, il nuovo sì; con il gestore attivo 409', function () {
    $c = invitedClient($this);
    $first = lastInvitationToken($c['tenant']);

    panelPost($this, '/api/v1/admin/platform/clients/casa-invito/invitation')
        ->assertOk()->assertJsonPath('data.owner.status', 'INVITED');
    $second = lastInvitationToken($c['tenant']);

    expect($second)->not->toBe($first)
        ->and(invitationOutbox($c['tenant']))->toHaveCount(2)
        ->and(invitationAudit($c['tenant'], 'tenant.invitation_sent'))->toHaveCount(2);

    acceptInvitation($this, $first)->assertStatus(422)->assertJsonPath('error.code', 'INVITATION_INVALID');
    acceptInvitation($this, $second)->assertNoContent();

    asPlatformUser($this, $c['admin']);
    panelPost($this, '/api/v1/admin/platform/clients/casa-invito/invitation')
        ->assertStatus(409)->assertJsonPath('error.code', 'OWNER_ALREADY_ACTIVE');

    // Un proprietario creato da riga di comando con la MFA attiva non si può reinvitare.
    $existing = panelUser();
    panelPost($this, '/api/v1/admin/platform/clients/'.tenantSlug($existing['tenant']).'/invitation')
        ->assertStatus(409)->assertJsonPath('error.code', 'OWNER_ALREADY_ACTIVE');
});

it('annullamento: il link non vale più, lo stato lo mostra, si può reinviare', function () {
    $c = invitedClient($this);
    $token = lastInvitationToken($c['tenant']);

    panelPost($this, '/api/v1/admin/platform/clients/casa-invito/invitation/revoke')
        ->assertOk()->assertJsonPath('data.owner.status', 'INVITE_REVOKED')->assertJsonPath('data.owner.invitation_expires_at', null);
    panelPost($this, '/api/v1/admin/platform/clients/casa-invito/invitation/revoke')
        ->assertStatus(409)->assertJsonPath('error.code', 'INVITATION_NOT_OPEN');

    expect(invitationAudit($c['tenant'], 'tenant.invitation_revoked'))->toHaveCount(1);
    acceptInvitation($this, $token)->assertStatus(422)->assertJsonPath('error.code', 'INVITATION_INVALID');
    expect(invitationAudit($c['tenant'], 'tenant.invitation_failed')->first()?->changes)->toBe(['reason' => 'revoked']);

    asPlatformUser($this, $c['admin']);
    panelPost($this, '/api/v1/admin/platform/clients/casa-invito/invitation')->assertOk()->assertJsonPath('data.owner.status', 'INVITED');
});

it('copia del link: solo con l\'invito aperto, ri-autenticazione e audit', function () {
    $c = invitedClient($this);
    $token = lastInvitationToken($c['tenant']);

    panelGet($this, '/api/v1/admin/platform/clients/casa-invito/invitation/link')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['url' => url('/app/invito#token='.$token)]);

    $audit = invitationAudit($c['tenant'], 'tenant.invitation_link_copied');
    expect($audit)->toHaveCount(1)->and($audit[0]->actor_id)->toBe($c['admin']->id)
        ->and(json_encode($audit[0]->changes))->not->toContain($token);

    // Senza password confermata.
    asPlatformUser($this, $c['admin'], passwordConfirmed: false);
    panelGet($this, '/api/v1/admin/platform/clients/casa-invito/invitation/link')
        ->assertForbidden()->assertJsonPath('error.code', 'REAUTH_REQUIRED');

    // Invito annullato: niente link.
    asPlatformUser($this, $c['admin']);
    panelPost($this, '/api/v1/admin/platform/clients/casa-invito/invitation/revoke')->assertOk();
    panelGet($this, '/api/v1/admin/platform/clients/casa-invito/invitation/link')
        ->assertStatus(409)->assertJsonPath('error.code', 'INVITATION_NOT_OPEN');
});

it('copia del link: 404 dove le email partono davvero, sempre in produzione', function () {
    invitedClient($this);

    config(['platform.invitation_link_visible' => false]);
    panelGet($this, '/api/v1/admin/platform/clients/casa-invito/invitation/link')->assertNotFound();

    config(['platform.invitation_link_visible' => true]);
    app()->instance('env', 'production');
    expect(TenantInvitations::linkVisible())->toBeFalse();
    app()->instance('env', 'testing');
    expect(TenantInvitations::linkVisible())->toBeTrue();
});

it('le azioni sull\'invito sono 404 per proprietari e operatori di supporto', function (bool $operator) {
    $c = invitedClient($this);
    $member = panelUser();
    $member['user']->forceFill(['is_platform_operator' => $operator])->save();
    asPlatformUser($this, $member['user']);

    panelPost($this, '/api/v1/admin/platform/clients/casa-invito/invitation')->assertNotFound();
    panelPost($this, '/api/v1/admin/platform/clients/casa-invito/invitation/revoke')->assertNotFound();
    panelGet($this, '/api/v1/admin/platform/clients/casa-invito/invitation/link')->assertNotFound();

    expect(invitationOutbox($c['tenant']))->toHaveCount(1);
})->with(['proprietario' => false, 'operatore di supporto' => true]);

it('accettazione: al massimo 10 tentativi all\'ora per IP', function () {
    foreach (range(1, 10) as $_) {
        acceptInvitation($this, 'token-inventato', ip: '10.9.9.9')->assertStatus(422);
    }

    acceptInvitation($this, 'token-inventato', ip: '10.9.9.9')->assertStatus(429)->assertJsonPath('error.code', 'RATE_LIMITED');
    acceptInvitation($this, 'token-inventato', ip: '10.9.9.10')->assertStatus(422);
});

it('gli inviti di un cliente non si vedono dal contesto di un altro (RLS)', function () {
    $c = invitedClient($this);
    $other = createTenantRow();

    expect(inTenant($other, fn () => DB::table('tenant_invitations')->count()))->toBe(0)
        ->and(inTenant($c['tenant'], fn () => DB::table('tenant_invitations')->count()))->toBe(1)
        ->and(DB::table('tenant_invitations')->count())->toBe(0);
});

it('la password dimenticata di un invitato porta lo stato a PASSWORD_SET', function () {
    $c = invitedClient($this);

    panelPost($this, '/api/v1/admin/auth/password/forgot', ['email' => 'invitato@example.test'])->assertStatus(202);
    $encrypted = DB::table('user_password_resets')->where('user_id', $c['owner']->id)->value('token_encrypted');
    panelPost($this, '/api/v1/admin/auth/password/reset', ['token' => Crypt::decryptString((string) $encrypted), 'password' => INVITED_PASSWORD, 'password_confirmation' => INVITED_PASSWORD])
        ->assertNoContent();

    asPlatformUser($this, $c['admin']);
    expect(ownerStatusOf($this, 'casa-invito'))->toBe('PASSWORD_SET');
    panelPost($this, '/api/v1/admin/platform/clients/casa-invito/invitation')->assertStatus(409)->assertJsonPath('error.code', 'OWNER_ALREADY_ACTIVE');
});
