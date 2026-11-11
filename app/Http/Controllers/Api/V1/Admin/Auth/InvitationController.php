<?php

namespace App\Http\Controllers\Api\V1\Admin\Auth;

use App\Domain\Tenancy\Auth\PasswordPolicy;
use App\Domain\Tenancy\Platform\PlatformAdmins;
use App\Domain\Tenancy\Platform\TenantInvitations;
use App\Http\Api\ApiError;
use App\Http\Controllers\Controller;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Accettazione dell'invito del gestore (11.3, ADR-0023 punto 4) o di un amministratore della piattaforma
 * (12.8, ADR-0024): token del link e nuova password con
 * PasswordPolicy. Non apre la sessione: dopo serve il login, poi la configurazione della MFA (08).
 * Limite di tentativi per IP; un unico esito per ogni token non valido (INVITATION_INVALID).
 */
final class InvitationController extends Controller
{
    public function __construct(
        private readonly TenantInvitations $invitations,
        private readonly PlatformAdmins $admins,
        private readonly RateLimiter $limiter,
    ) {}

    public function accept(Request $request): Response|JsonResponse
    {
        $key = 'invitation-accept:ip:'.hash('sha256', (string) $request->ip());

        if ($this->limiter->tooManyAttempts($key, (int) config('platform.invitation_accept_per_ip_per_hour'))) {
            return ApiError::response(429, 'RATE_LIMITED', [], ['Retry-After' => (string) max(1, $this->limiter->availableIn($key))]);
        }

        $this->limiter->hit($key, 3600);

        $request->validate([
            'token' => ['required', 'string', 'max:200'],
            'password' => [...PasswordPolicy::rules(), 'confirmed'],
        ]);

        $token = $request->string('token')->toString();
        $password = $request->string('password')->toString();
        // 12.8: stessa pagina e stesso endpoint per gli inviti degli amministratori della piattaforma.
        $accepted = $this->admins->accept($token, $password) ?? $this->invitations->accept($token, $password);

        if (! $accepted) {
            return ApiError::response(422, 'INVITATION_INVALID');
        }

        return response()->noContent();
    }
}
