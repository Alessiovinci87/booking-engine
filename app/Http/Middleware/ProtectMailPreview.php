<?php

namespace App\Http\Middleware;

use App\Domain\Communications\MailPreviewBox;
use App\Domain\Tenancy\Auth\PanelSession;
use App\Domain\Tenancy\Auth\UserTenants;
use App\Domain\Tenancy\Enums\MemberRole;
use App\Domain\Tenancy\Models\TenantMember;
use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Casella di anteprima delle email (/dev/mail, 6.1; ADR-0021). In locale è aperta, come prima. Nello
 * staging dimostrativo, dove è attiva solo con MAIL_PREVIEW_STAGING=true, serve un utente del pannello
 * con MFA verificata nella sessione e ruolo OWNER: chiunque altro riceve 404, come se la casella non
 * esistesse. In ogni altro ambiente la casella è spenta e la risposta è 404.
 */
final class ProtectMailPreview
{
    public function __construct(
        private readonly MailPreviewBox $box,
        private readonly UserTenants $userTenants,
        private readonly TenantContext $tenants,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->box->enabled(), 404);

        if (app()->environment('local')) {
            return $next($request);
        }

        abort_unless($this->isVerifiedOwner($request), 404);

        return $next($request);
    }

    private function isVerifiedOwner(Request $request): bool
    {
        $user = $request->user();

        if (! $user instanceof User || $user->is_platform_operator || ! $user->hasMfaEnabled()) {
            return false;
        }

        if (! (new PanelSession($request->session()))->isMfaSatisfiedFor($user)) {
            return false;
        }

        $tenantId = $this->userTenants->primaryOf((string) $user->getAuthIdentifier());

        if ($tenantId === null) {
            return false;
        }

        $role = $this->tenants->run($tenantId, fn (): ?MemberRole => TenantMember::query()->where('user_id', $user->id)->first()?->role);

        return $role === MemberRole::OWNER;
    }
}
