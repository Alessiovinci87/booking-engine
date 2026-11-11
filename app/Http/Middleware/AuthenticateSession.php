<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\Auth\PanelSession;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession as SanctumAuthenticateSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * AuthenticateSession di Sanctum (config/sanctum.php): una sessione con l'hash della password di prima
 * si chiude come sempre, ma la risposta non emette cookie (PanelSession::withoutCookies). È la
 * richiesta partita prima del cambio password e arrivata dopo (6.11): un cookie nuovo sostituirebbe,
 * nel browser, la sessione rigenerata dal cambio.
 */
final class AuthenticateSession extends SanctumAuthenticateSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $stale = $request->hasSession() && $request->user() !== null && $this->passwordChangedSinceLogin($request);

        try {
            return parent::handle($request, $next);
        } catch (AuthenticationException $exception) {
            if ($stale) {
                (new PanelSession($request->session()))->withoutCookies();
            }

            throw $exception;
        }
    }

    /** Stessa condizione con cui Sanctum chiude la sessione: hash in sessione diverso da quello attuale. */
    private function passwordChangedSinceLogin(Request $request): bool
    {
        /** @var Collection<string, SessionGuard> $guards */
        $guards = Collection::make(Arr::wrap(config('sanctum.guard')))
            ->mapWithKeys(fn (string $guard): array => [$guard => $this->auth->guard($guard)])
            ->filter(fn ($guard): bool => $guard instanceof SessionGuard);

        return $guards->contains(fn (SessionGuard $guard, string $driver): bool => $request->session()->has('password_hash_'.$driver)
            && ! $this->validatePasswordHash($guard, $request->user()?->getAuthPassword(), (string) $request->session()->get('password_hash_'.$driver)));
    }
}
