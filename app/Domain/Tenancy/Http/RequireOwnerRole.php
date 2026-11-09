<?php

namespace App\Domain\Tenancy\Http;

use App\Domain\Tenancy\Enums\MemberRole;
use App\Domain\Tenancy\Models\TenantMember;
use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\TenantContext;
use App\Http\Api\ApiError;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Negazione predefinita per i ruoli diversi da OWNER (ADR-0020, issue #100): uscita, export, pagamenti e
 * rimborsi, Stripe, accessi di supporto. Va dopo il middleware `tenant` (la membership si legge con il
 * contesto del tenant). Un ruolo diverso da OWNER riceve 403 FORBIDDEN; la matrice dei permessi vera
 * arriverà con la gestione dei collaboratori.
 *
 * Gli operatori di supporto non sono membri: li governa EnforceSupportAccess (sola lettura), che ha già
 * rifiutato scritture e rotte con ri-autenticazione prima di arrivare qui.
 */
final class RequireOwnerRole
{
    public function __construct(private readonly TenantContext $tenants) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ApiError::response(401, 'UNAUTHENTICATED');
        }

        if ($user->is_platform_operator) {
            return $next($request);
        }

        $role = fn (): ?MemberRole => TenantMember::query()->where('user_id', $user->id)->first()?->role;
        $tenantId = $this->tenants->currentTenantId();

        if ($tenantId === null) {
            // Rotte "steps": il contesto non è aperto per tutta la richiesta, lo si apre per la sola lettura.
            $attribute = $request->attributes->get(WithTenantContext::TENANT_ATTRIBUTE);
            $current = is_string($attribute) ? $this->tenants->run($attribute, $role) : null;
        } else {
            $current = $role();
        }

        if ($current !== MemberRole::OWNER) {
            return ApiError::response(403, 'FORBIDDEN');
        }

        return $next($request);
    }
}
