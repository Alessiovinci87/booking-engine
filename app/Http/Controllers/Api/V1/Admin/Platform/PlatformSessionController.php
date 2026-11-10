<?php

namespace App\Http\Controllers\Api\V1\Admin\Platform;

use App\Domain\Tenancy\Auth\UserTenants;
use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\Platform\TenantInvitations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Area della piattaforma (11.1, ADR-0023): chi è l'amministratore collegato e se qui si può copiare il link
 * d'invito (11.3: mai in produzione). Nessun contesto di tenant.
 */
final class PlatformSessionController extends Controller
{
    public function __invoke(Request $request, UserTenants $userTenants): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse([
            'user' => ['id' => $user->id, 'email' => $user->email],
            'has_tenant' => $userTenants->primaryOf($user->id) !== null,
            'invitation_link_visible' => TenantInvitations::linkVisible(),
        ]);
    }
}
