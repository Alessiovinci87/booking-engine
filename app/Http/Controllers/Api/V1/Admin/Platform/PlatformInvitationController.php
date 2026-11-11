<?php

namespace App\Http\Controllers\Api\V1\Admin\Platform;

use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\Platform\TenantInvitations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Invito del gestore dalla pagina del cliente (11.3, ADR-0023 punto 4): reinvio, annullamento e, fuori
 * dalla produzione, copia del link. Tutte le azioni chiedono la password confermata (reauth).
 */
final class PlatformInvitationController extends Controller
{
    public function __construct(private readonly TenantInvitations $invitations) {}

    public function resend(Request $request, string $slug): JsonResponse
    {
        return new JsonResponse(['data' => $this->invitations->resend($slug, $this->admin($request))->toArray()]);
    }

    public function revoke(Request $request, string $slug): JsonResponse
    {
        return new JsonResponse(['data' => $this->invitations->revoke($slug, $this->admin($request))->toArray()]);
    }

    /** GET e non POST: il link non deve finire nella cache delle risposte idempotenti. */
    public function link(Request $request, string $slug): JsonResponse
    {
        return new JsonResponse(['url' => $this->invitations->link($slug, $this->admin($request))], 200, ['Cache-Control' => 'no-store']);
    }

    private function admin(Request $request): User
    {
        /** @var User $admin */
        $admin = $request->user();

        return $admin;
    }
}
