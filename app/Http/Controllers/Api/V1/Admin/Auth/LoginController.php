<?php

namespace App\Http\Controllers\Api\V1\Admin\Auth;

use App\Domain\Tenancy\Audit\AuditActor;
use App\Domain\Tenancy\Audit\AuditLogger;
use App\Domain\Tenancy\Auth\LoginService;
use App\Domain\Tenancy\Auth\PanelSession;
use App\Domain\Tenancy\Auth\TrustedDevices;
use App\Domain\Tenancy\Auth\UserTenants;
use App\Http\Api\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Auth\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Accesso al pannello con email e password (08). Il primo fattore apre la sessione; ogni API admin
 * richiede poi la MFA verificata (EnsureMfaVerified). Da un dispositivo ricordato (ADR-0026) la MFA della
 * sessione risulta già verificata.
 */
final class LoginController extends Controller
{
    public function __invoke(
        LoginRequest $request,
        LoginService $login,
        TrustedDevices $devices,
        AuditLogger $audit,
        UserTenants $userTenants,
    ): JsonResponse {
        if (! $request->hasSession()) {
            return ApiError::response(401, 'UNAUTHENTICATED');
        }

        $result = $login->attempt($request->string('email')->toString(), $request->string('password')->toString(), $request->ip());

        if ($result->throttled) {
            return ApiError::response(429, 'RATE_LIMITED', [], ['Retry-After' => (string) $result->retryAfter]);
        }

        if ($result->user === null) {
            return ApiError::response(401, 'INVALID_CREDENTIALS');
        }

        $user = $result->user;
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $session = new PanelSession($request->session());
        $session->start();

        // Dispositivo ricordato (ADR-0026): la password resta obbligatoria, il codice no.
        $device = $devices->recognize($user, $request);

        if ($device !== null) {
            $session->markMfaVerified(PanelSession::MFA_BY_TRUSTED_DEVICE);
            $user->forceFill(['last_login_at' => now()])->save();
            $audit->record('auth.mfa.verified', 'user', $user->id, ['method' => 'trusted_device', 'device_id' => $device->id], $userTenants->primaryOf($user->id), AuditActor::user($user->id));
        }

        return new JsonResponse([
            'mfa_setup_required' => ! $user->hasMfaEnabled(),
            'mfa_verified' => $device !== null,
        ]);
    }
}
