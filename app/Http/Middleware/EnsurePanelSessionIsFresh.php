<?php

namespace App\Http\Middleware;

use App\Domain\Tenancy\Auth\PanelSession;
use App\Domain\Tenancy\Models\User;
use App\Http\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Scadenza della sessione del pannello (08): 2 ore di inattività e 12 ore dal login. Una sessione
 * scaduta viene chiusa e la richiesta risponde 401 UNAUTHENTICATED. Vale anche per le sessioni iniziate
 * prima di una revoca (`users.sessions_revoked_at`: 6.10 user:reset-mfa, 6.11 cambio e reimpostazione
 * della password), tranne quella che ha cambiato la password e ha preso atto della revoca. La
 * risposta a una sessione revocata non emette cookie (PanelSession::withoutCookies).
 */
final class EnsurePanelSessionIsFresh
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $panel = new PanelSession($request->session());

        // Segno lasciato dal cambio password (ADR-0028): niente utente, 401 senza cookie e senza chiuderlo,
        // perché deve valere anche per le richieste in ritardo successive. Di solito risponde già
        // auth:sanctum, che viene prima.
        if ($panel->isSupersededRecently()) {
            return ApiError::response(401, 'UNAUTHENTICATED');
        }

        $user = $request->user();
        $revokedAt = $user instanceof User ? $user->sessions_revoked_at : null;

        $expired = $panel->isExpired(
            (int) config('security.session.idle_minutes') * 60,
            (int) config('security.session.absolute_minutes') * 60,
        );
        $revoked = $revokedAt !== null && $panel->startedNotAfter($revokedAt) && ! $panel->hasAcknowledged($revokedAt);

        if ($expired || $revoked) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // Sessione revocata: chiusa sul server, ma senza cookie nuovi nella risposta, che nel
            // browser sostituirebbero la sessione rigenerata dal cambio password (6.11).
            if ($revoked) {
                (new PanelSession($request->session()))->withoutCookies();
            }

            return ApiError::response(401, 'UNAUTHENTICATED');
        }

        $panel->touch();

        return $next($request);
    }
}
