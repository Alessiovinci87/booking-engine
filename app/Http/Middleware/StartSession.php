<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\Auth\PanelSession;
use Illuminate\Contracts\Session\Session;
use Illuminate\Session\Middleware\StartSession as FrameworkStartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * StartSession del framework, senza cookie di sessione quando la sessione lo chiede
 * (PanelSession::withoutCookies: risposta a una sessione revocata, 6.11). Registrata al posto di
 * quella del framework in AppServiceProvider, perché Sanctum la usa per nome di classe.
 */
final class StartSession extends FrameworkStartSession
{
    protected function addCookieToResponse(Response $response, Session $session)
    {
        if ((new PanelSession($session))->cookiesSuppressed()) {
            // La sessione orfana non si salva con il segno: resta vuota e il garbage collector la elimina.
            $session->flush();

            return;
        }

        parent::addCookieToResponse($response, $session);
    }
}
