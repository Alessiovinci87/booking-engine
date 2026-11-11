<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\Auth\PanelSession;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken as FrameworkValidateCsrfToken;

/**
 * Controllo CSRF del framework (config/sanctum.php), senza il cookie XSRF-TOKEN quando la sessione lo
 * chiede (PanelSession::withoutCookies, 6.11): un token della sessione orfana sostituirebbe quello della
 * sessione buona e la POST successiva risponderebbe 419.
 */
final class ValidateCsrfToken extends FrameworkValidateCsrfToken
{
    protected function addCookieToResponse($request, $response)
    {
        if ($request->hasSession() && (new PanelSession($request->session()))->cookiesSuppressed()) {
            return $response;
        }

        return parent::addCookieToResponse($request, $response);
    }
}
