<?php

use App\Domain\Tenancy\Auth\RecoveryCodes;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/*
 * 6.11, corsa dopo il cambio password (rapporto M11, problemi aperti): una richiesta partita con la
 * sessione di prima e arrivata dopo il cambio non deve sostituire la sessione nuova.
 *
 * A differenza degli altri test di autenticazione (sessione condivisa con withSession), qui ogni
 * richiesta porta solo il suo cookie e trova un'istanza di sessione nuova, come nel browser: driver
 * "file" in una cartella temporanea, guardie e driver dimenticati tra una richiesta e l'altra.
 */

const RACE_NEW_PASSWORD = 'nuova-password-corsa-sessione-2027';

beforeEach(function () {
    // Have I Been Pwned simulato: nessuna password compromessa.
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);
    $this->sessionDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'be-sessions-'.bin2hex(random_bytes(6));
    mkdir($this->sessionDir);
    config(['session.driver' => 'file', 'session.files' => $this->sessionDir]);
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->sessionDir);
});

/** Richiesta del pannello con il solo cookie di sessione indicato (o nessuno). */
function withSessionCookie(object $test, string $method, string $uri, ?string $sessionId, array $data = []): TestResponse
{
    // Un'istanza di sessione nuova per richiesta, la stessa per StartSession e per le guardie.
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app('auth')->forgetGuards();
    // Nessun cookie né header rimasto dalla richiesta precedente.
    (fn () => $this->defaultCookies = [])->call($test);
    $test->flushHeaders();

    if ($sessionId !== null) {
        $test->withCookie(config('session.cookie'), $sessionId);
    }

    $headers = ['Referer' => TEST_PANEL_ORIGIN.'/app'];

    if ($method === 'POST') {
        $headers['Idempotency-Key'] = uuid7();
    }

    // json() invia i cookie solo con withCredentials, come fetch con credentials: 'same-origin'.
    return $test->withCredentials()->withHeaders($headers)->json($method, $uri, $data);
}

function sessionCookieOf(TestResponse $response): ?string
{
    return $response->getCookie(config('session.cookie'))?->getValue();
}

/** Login e MFA come il pannello; restituisce l'ID della sessione completa. */
function fullLogin(object $test, string $email, array $mfa): string
{
    $login = withSessionCookie($test, 'POST', '/api/v1/admin/auth/login', null, ['email' => $email, 'password' => TEST_PANEL_PASSWORD]);
    $login->assertOk();
    $verify = withSessionCookie($test, 'POST', '/api/v1/admin/auth/mfa/verify', sessionCookieOf($login), $mfa);
    $verify->assertOk();

    return (string) sessionCookieOf($verify);
}

it('una richiesta con la sessione di prima, arrivata dopo il cambio password, non sostituisce la sessione nuova', function () {
    $p = panelUser();
    $recovery = app(RecoveryCodes::class)->regenerate($p['user']);

    $current = fullLogin($this, $p['user']->email, ['code' => currentOtp((string) $p['secret'])]);
    $other = fullLogin($this, $p['user']->email, ['recovery_code' => $recovery[0]]);
    withSessionCookie($this, 'GET', '/api/v1/admin/me', $current)->assertOk();
    withSessionCookie($this, 'GET', '/api/v1/admin/me', $other)->assertOk();

    $change = withSessionCookie($this, 'POST', '/api/v1/admin/auth/password', $current, [
        'current_password' => TEST_PANEL_PASSWORD,
        'password' => RACE_NEW_PASSWORD,
        'password_confirmation' => RACE_NEW_PASSWORD,
    ]);
    $change->assertNoContent();
    $regenerated = sessionCookieOf($change);
    expect($regenerated)->not->toBeNull()->not->toBe($current);

    // La richiesta partita prima del cambio con il vecchio cookie: 401, nessun cookie che sostituisca
    // quelli del browser (né sessione né XSRF-TOKEN).
    $stale = withSessionCookie($this, 'GET', '/api/v1/admin/me', $current);
    $stale->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
    expect(sessionCookieOf($stale))->toBeNull()
        ->and($stale->getCookie('XSRF-TOKEN', false))->toBeNull();

    // La sessione corrente resta, anche dopo la risposta in ritardo; la vecchia è chiusa sul server.
    withSessionCookie($this, 'GET', '/api/v1/admin/me', $regenerated)->assertOk();
    withSessionCookie($this, 'GET', '/api/v1/admin/me', $current)->assertUnauthorized();

    // L'altra sessione dello stesso utente è revocata.
    withSessionCookie($this, 'GET', '/api/v1/admin/me', $other)->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
    withSessionCookie($this, 'GET', '/api/v1/admin/me', $regenerated)->assertOk();
});

it('più richieste in ritardo con la sessione di prima non sostituiscono la sessione nuova (E2E m6-password, 12/11/2026)', function () {
    $p = panelUser();
    $current = fullLogin($this, $p['user']->email, ['code' => currentOtp((string) $p['secret'])]);

    $change = withSessionCookie($this, 'POST', '/api/v1/admin/auth/password', $current, [
        'current_password' => TEST_PANEL_PASSWORD,
        'password' => RACE_NEW_PASSWORD,
        'password_confirmation' => RACE_NEW_PASSWORD,
    ]);
    $change->assertNoContent();
    $regenerated = sessionCookieOf($change);

    // Il pannello chiede i calendari di ogni unità a catena: tre richieste partite prima del cambio,
    // con il vecchio cookie, arrivano dopo. Nessuna deve emettere cookie (prima la seconda e la terza
    // ricevevano una sessione nuova e vuota, che nel browser sostituiva quella rigenerata).
    foreach (['/api/v1/admin/me', '/api/v1/admin/properties', '/api/v1/admin/auth/session'] as $uri) {
        $stale = withSessionCookie($this, 'GET', $uri, $current);
        $stale->assertUnauthorized();
        expect(sessionCookieOf($stale))->toBeNull("cookie di sessione da {$uri}")
            ->and($stale->getCookie('XSRF-TOKEN', false))->toBeNull("XSRF-TOKEN da {$uri}");
    }

    // Anche una POST in ritardo (token CSRF della sessione di prima) non emette cookie.
    $stalePost = withSessionCookie($this, 'POST', '/api/v1/admin/auth/logout', $current);
    expect($stalePost->status())->toBeIn([401, 419])
        ->and(sessionCookieOf($stalePost))->toBeNull()
        ->and($stalePost->getCookie('XSRF-TOKEN', false))->toBeNull();

    withSessionCookie($this, 'GET', '/api/v1/admin/me', $regenerated)->assertOk();
});

it('la vecchia sessione di chi ha cambiato la password non contiene più l\'accesso', function () {
    $p = panelUser();
    $current = fullLogin($this, $p['user']->email, ['code' => currentOtp((string) $p['secret'])]);

    withSessionCookie($this, 'POST', '/api/v1/admin/auth/password', $current, [
        'current_password' => TEST_PANEL_PASSWORD,
        'password' => RACE_NEW_PASSWORD,
        'password_confirmation' => RACE_NEW_PASSWORD,
    ])->assertNoContent();

    // Nel deposito delle sessioni, sotto il vecchio ID resta solo il segno, senza utente né MFA.
    app('session')->forgetDrivers();
    $store = app('session')->driver();
    $store->setId($current);
    $store->start();
    $stored = $store->all();
    expect($stored)->toHaveKey('panel.superseded_at')
        ->and(array_keys($stored))->each->not->toStartWith('login_')
        ->and($stored)->not->toHaveKey('panel.mfa_verified_at');
});

it('passata la finestra delle richieste in ritardo, il vecchio cookie riceve di nuovo una sessione nuova', function () {
    $p = panelUser();
    $current = fullLogin($this, $p['user']->email, ['code' => currentOtp((string) $p['secret'])]);

    withSessionCookie($this, 'POST', '/api/v1/admin/auth/password', $current, [
        'current_password' => TEST_PANEL_PASSWORD,
        'password' => RACE_NEW_PASSWORD,
        'password_confirmation' => RACE_NEW_PASSWORD,
    ])->assertNoContent();

    // Un browser rimasto con il vecchio cookie non resta bloccato: dopo la finestra può accedere di nuovo.
    $this->travel((int) config('security.session.superseded_grace_seconds') + 1)->seconds();

    $late = withSessionCookie($this, 'GET', '/api/v1/admin/auth/session', $current);
    $late->assertUnauthorized();
    expect(sessionCookieOf($late))->not->toBeNull()
        ->and($late->getCookie('XSRF-TOKEN', false))->not->toBeNull();
});

it('una sessione scaduta continua a ricevere il cookie di una sessione nuova', function () {
    $p = panelUser();
    $session = fullLogin($this, $p['user']->email, ['code' => currentOtp((string) $p['secret'])]);

    $this->travel((int) config('security.session.idle_minutes') + 1)->minutes();

    $expired = withSessionCookie($this, 'GET', '/api/v1/admin/me', $session);
    $expired->assertUnauthorized();
    expect(sessionCookieOf($expired))->not->toBeNull();
});
