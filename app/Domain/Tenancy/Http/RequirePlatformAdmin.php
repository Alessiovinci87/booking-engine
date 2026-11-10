<?php

namespace App\Domain\Tenancy\Http;

use App\Domain\Tenancy\Models\User;
use App\Http\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Area della piattaforma (11.1, ADR-0023 punto 1): solo per gli utenti con `is_platform_admin`. Chiunque
 * altro, compresi proprietari e operatori di supporto, riceve 404 come per una risorsa che non esiste (08):
 * l'area non si rivela. Va dopo `mfa`, che ha già preteso la MFA verificata nella sessione.
 * Alias di rotta: "platform.admin".
 */
final class RequirePlatformAdmin
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ApiError::response(401, 'UNAUTHENTICATED');
        }

        if (! $user->is_platform_admin) {
            return ApiError::response(404, 'NOT_FOUND');
        }

        return $next($request);
    }
}
