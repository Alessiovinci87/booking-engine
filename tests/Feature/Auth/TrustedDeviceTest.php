<?php

use App\Domain\Tenancy\Auth\TrustedDevices;
use App\Domain\Tenancy\Jobs\PruneTrustedDevicesJob;
use App\Domain\Tenancy\Models\TrustedDevice;
use App\Domain\Tenancy\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
 * Dispositivo ricordato (ADR-0026): dopo un codice valido con la spunta, per 30 giorni il login con la
 * password su quel browser verifica anche la MFA. Mai per amministratori della piattaforma e operatori;
 * ogni revoca delle sessioni invalida i dispositivi.
 */

const CHROME_WINDOWS_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';

function panelLogin(TestCase $test, User $user, ?string $deviceToken = null): TestResponse
{
    $test->flushSession();
    app('auth')->forgetGuards();

    if ($deviceToken !== null) {
        $test->withCredentials()->withCookie(TrustedDevices::COOKIE, $deviceToken);
    }

    return panelPost($test, '/api/v1/admin/auth/login', ['email' => $user->email, 'password' => TEST_PANEL_PASSWORD]);
}

/** Login con il codice e la spunta: restituisce il token del cookie del dispositivo. */
function rememberDevice(TestCase $test, array $p): string
{
    panelLogin($test, $p['user'])->assertOk()->assertJsonPath('mfa_verified', false);

    // Anti-replay del TOTP (08): lo stesso codice non vale due volte; qui si ricorda più di un dispositivo
    // nello stesso intervallo di 30 secondi.
    cache()->forget('mfa:last-timestep:'.$p['user']->id);

    $response = $test->withHeader('User-Agent', CHROME_WINDOWS_UA)
        ->postJson('/api/v1/admin/auth/mfa/verify', ['code' => currentOtp($p['secret']), 'remember_device' => true])
        ->assertOk();

    $cookie = $response->getCookie(TrustedDevices::COOKIE, false);
    expect($cookie)->not->toBeNull();

    // Il cookie arriva cifrato da EncryptCookies: il test lo rimanda com'è, come il browser.
    return decryptedDeviceToken($response);
}

function decryptedDeviceToken(TestResponse $response): string
{
    $value = $response->getCookie(TrustedDevices::COOKIE)?->getValue();
    expect($value)->toBeString();

    return (string) $value;
}

it('ricorda il dispositivo e al login successivo non chiede il codice', function () {
    $p = panelUser();
    $token = rememberDevice($this, $p);

    $cookie = DB::table('trusted_devices')->where('user_id', $p['user']->id)->first();
    expect($cookie)->not->toBeNull()
        ->and($cookie->token_hash)->toBe(TrustedDevices::hash($token))
        ->and($cookie->browser)->toBe('Chrome')
        ->and($cookie->platform)->toBe('Windows');

    panelLogin($this, $p['user'], $token)->assertOk()->assertJsonPath('mfa_verified', true);

    $this->getJson('/api/v1/admin/auth/session')->assertOk()->assertJsonPath('mfa_verified', true);
    panelGet($this, '/api/v1/admin/me')->assertOk();

    expect(inTenant($p['tenant'], fn () => DB::table('audit_log')->where('action', 'auth.mfa.verified')->whereRaw("changes->>'method' = 'trusted_device'")->exists()))->toBeTrue();
});

it('emette un cookie HttpOnly, SameSite=Strict, limitato alle rotte di accesso, di 30 giorni', function () {
    $p = panelUser();
    panelLogin($this, $p['user'])->assertOk();

    $cookie = $this->postJson('/api/v1/admin/auth/mfa/verify', ['code' => currentOtp($p['secret']), 'remember_device' => true])
        ->assertOk()
        ->getCookie(TrustedDevices::COOKIE, false);

    expect($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('strict')
        ->and($cookie->getPath())->toBe('/api/v1/admin/auth')
        ->and(abs($cookie->getExpiresTime() - now()->addDays(30)->getTimestamp()))->toBeLessThan(5);

    $device = TrustedDevice::query()->where('user_id', $p['user']->id)->firstOrFail();
    expect(abs($device->expires_at->getTimestamp() - now()->addDays(30)->getTimestamp()))->toBeLessThan(5);
});

it('senza la spunta non ricorda niente', function () {
    $p = panelUser();
    panelLogin($this, $p['user'])->assertOk();

    $response = $this->postJson('/api/v1/admin/auth/mfa/verify', ['code' => currentOtp($p['secret'])])->assertOk();

    expect($response->getCookie(TrustedDevices::COOKIE, false))->toBeNull()
        ->and(DB::table('trusted_devices')->count())->toBe(0);
});

it('la password resta obbligatoria anche dal dispositivo ricordato', function () {
    $p = panelUser();
    $token = rememberDevice($this, $p);

    $this->flushSession();
    app('auth')->forgetGuards();
    $this->withCredentials()->withCookie(TrustedDevices::COOKIE, $token);
    panelPost($this, '/api/v1/admin/auth/login', ['email' => $p['user']->email, 'password' => 'sbagliata-sbagliata'])
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
});

it('non vale scaduto, sconosciuto o di un altro utente', function () {
    $p = panelUser();
    $other = panelUser();
    $token = rememberDevice($this, $p);

    panelLogin($this, $other['user'], $token)->assertOk()->assertJsonPath('mfa_verified', false);
    panelLogin($this, $p['user'], str_repeat('a', 64))->assertOk()->assertJsonPath('mfa_verified', false);

    $this->travel(31)->days();
    panelLogin($this, $p['user'], $token)->assertOk()->assertJsonPath('mfa_verified', false);
});

it('non si offre né vale per amministratori della piattaforma e operatori di supporto', function (string $flag) {
    $p = panelUser();
    $p['user']->forceFill([$flag => true])->save();
    panelLogin($this, $p['user'])->assertOk();

    $this->getJson('/api/v1/admin/auth/session')->assertOk()->assertJsonPath('trusted_device_available', false);

    $response = $this->postJson('/api/v1/admin/auth/mfa/verify', ['code' => currentOtp($p['secret']), 'remember_device' => true])->assertOk();
    expect($response->getCookie(TrustedDevices::COOKIE, false))->toBeNull()
        ->and(DB::table('trusted_devices')->count())->toBe(0);
})->with(['is_platform_admin', 'is_platform_operator']);

it('torna a chiedere il codice se il permesso di piattaforma arriva dopo', function () {
    $p = panelUser();
    $token = rememberDevice($this, $p);

    $p['user']->forceFill(['is_platform_admin' => true])->save();
    panelLogin($this, $p['user'], $token)->assertOk()->assertJsonPath('mfa_verified', false);

    // Sessione già verificata col dispositivo quando il permesso arriva.
    $p['user']->forceFill(['is_platform_admin' => false])->save();
    panelLogin($this, $p['user'], $token)->assertOk()->assertJsonPath('mfa_verified', true);
    $p['user']->forceFill(['is_platform_admin' => true])->save();
    // Richiesta successiva: l'utente si rilegge dal database, come in produzione.
    app('auth')->forgetGuards();

    $this->getJson('/api/v1/admin/auth/session')->assertOk()->assertJsonPath('mfa_verified', false);
    panelGet($this, '/api/v1/admin/platform/summary')->assertUnauthorized()->assertJsonPath('error.code', 'MFA_REQUIRED');
});

it('il cambio password invalida tutti i dispositivi, anche quello da cui è stato fatto', function () {
    $p = panelUser();
    $token = rememberDevice($this, $p);
    panelLogin($this, $p['user'], $token)->assertOk()->assertJsonPath('mfa_verified', true);

    $new = 'Un-altra-password-lunga-2026!';
    $this->postJson('/api/v1/admin/auth/password', ['current_password' => TEST_PANEL_PASSWORD, 'password' => $new, 'password_confirmation' => $new])
        ->assertNoContent();

    $this->flushSession();
    app('auth')->forgetGuards();
    $this->withCredentials()->withCookie(TrustedDevices::COOKIE, $token);
    panelPost($this, '/api/v1/admin/auth/login', ['email' => $p['user']->email, 'password' => $new])
        ->assertOk()
        ->assertJsonPath('mfa_verified', false);
});

it('user:reset-mfa invalida i dispositivi', function () {
    $p = panelUser();
    $token = rememberDevice($this, $p);

    $this->artisan('user:reset-mfa', ['email' => $p['user']->email, '--reason' => 'Telefono perso, identità verificata per telefono'])
        ->expectsConfirmation('Hai verificato l\'identità per telefono e vuoi azzerare MFA e codici di recupero?', 'yes')
        ->assertSuccessful();

    panelLogin($this, $p['user'], $token)->assertOk()
        ->assertJsonPath('mfa_setup_required', true)
        ->assertJsonPath('mfa_verified', false);
});

it('elenca i dispositivi e revoca uno o tutti', function () {
    $p = panelUser();
    $token = rememberDevice($this, $p);
    rememberDevice($this, $p);

    panelLogin($this, $p['user'], $token)->assertOk()->assertJsonPath('mfa_verified', true);
    $this->withCredentials()->withCookie(TrustedDevices::COOKIE, $token);
    $list = panelGet($this, '/api/v1/admin/auth/devices')->assertOk()->json('data');

    expect($list)->toHaveCount(2)
        ->and(collect($list)->where('current', true))->toHaveCount(1)
        ->and(array_keys($list[0]))->toBe(['id', 'browser', 'platform', 'created_at', 'last_used_at', 'expires_at', 'current']);

    $other = collect($list)->firstWhere('current', false);
    panelPost($this, "/api/v1/admin/auth/devices/{$other['id']}/revoke")->assertNoContent();
    expect(DB::table('trusted_devices')->where('user_id', $p['user']->id)->count())->toBe(1);

    $current = collect($list)->firstWhere('current', true);
    $this->withCredentials()->withCookie(TrustedDevices::COOKIE, $token);
    $revoke = panelPost($this, "/api/v1/admin/auth/devices/{$current['id']}/revoke")->assertNoContent();
    expect($revoke->getCookie(TrustedDevices::COOKIE, false)?->getExpiresTime())->toBeLessThan(now()->getTimestamp());

    rememberDevice($this, $p);
    panelPost($this, '/api/v1/admin/auth/devices/revoke-all')->assertNoContent();
    expect(DB::table('trusted_devices')->where('user_id', $p['user']->id)->count())->toBe(0);
});

it('non revoca i dispositivi di un altro utente', function () {
    $p = panelUser();
    $other = panelUser();
    rememberDevice($this, $other);
    $deviceId = DB::table('trusted_devices')->where('user_id', $other['user']->id)->value('id');

    $this->flushSession();
    app('auth')->forgetGuards();
    actingAsPanelUser($this, $p['user']);
    panelPost($this, "/api/v1/admin/auth/devices/{$deviceId}/revoke")->assertNotFound();
    panelPost($this, '/api/v1/admin/auth/devices/revoke-all')->assertNoContent();

    expect(DB::table('trusted_devices')->where('user_id', $other['user']->id)->count())->toBe(1);
});

it('le rotte dei dispositivi chiedono la MFA verificata', function () {
    $p = panelUser();
    actingAsPanelUser($this, $p['user'], mfaVerified: false);

    panelGet($this, '/api/v1/admin/auth/devices')->assertUnauthorized()->assertJsonPath('error.code', 'MFA_REQUIRED');
});

it('la pulizia notturna cancella i dispositivi scaduti e quelli invalidati da una revoca', function () {
    $keep = panelUser();
    $expired = panelUser();
    $revoked = panelUser();
    rememberDevice($this, $keep);
    rememberDevice($this, $expired);
    rememberDevice($this, $revoked);

    DB::table('trusted_devices')->where('user_id', $expired['user']->id)->update(['created_at' => now()->subDays(40), 'expires_at' => now()->subDays(10)]);
    $revoked['user']->forceFill(['sessions_revoked_at' => now()->addSecond()])->save();

    (new PruneTrustedDevicesJob)->handle(app(TrustedDevices::class));

    expect(DB::table('trusted_devices')->pluck('user_id')->all())->toBe([$keep['user']->id]);
});

it('registra nell\'audit solo ID, senza email né token', function () {
    $p = panelUser();
    $token = rememberDevice($this, $p);
    panelPost($this, '/api/v1/admin/auth/devices/revoke-all')->assertNoContent();

    $rows = inTenant($p['tenant'], fn () => DB::table('audit_log')->where('action', 'like', 'auth.trusted_device.%')->get());
    expect($rows)->toHaveCount(2);

    foreach ($rows as $row) {
        expect((string) $row->changes)->not->toContain($p['user']->email)
            ->and((string) $row->changes)->not->toContain($token)
            ->and((string) $row->changes)->not->toContain('Chrome');
    }
});

it('ricava browser e sistema in forma generica dallo User-Agent', function (?string $ua, ?string $browser, ?string $platform) {
    expect(TrustedDevices::describe($ua))->toBe([$browser, $platform]);
})->with([
    [CHROME_WINDOWS_UA, 'Chrome', 'Windows'],
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1', 'Safari', 'iOS'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36 Edg/130.0', 'Edge', 'Windows'],
    ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14.0; rv:132.0) Gecko/20100101 Firefox/132.0', 'Firefox', 'macOS'],
    [null, null, null],
]);
