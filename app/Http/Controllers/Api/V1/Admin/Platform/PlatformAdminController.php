<?php

namespace App\Http\Controllers\Api\V1\Admin\Platform;

use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\Platform\PlatformAdmins;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Platform\StorePlatformAdminRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Pagina "Amministratori" dell'area della piattaforma (12.8, ADR-0024; 07 /admin/platform/admins):
 * elenco, nuovo amministratore con invito, reinvio, copia del link fuori dalla produzione e revoca. Le
 * azioni chiedono la password confermata (reauth); quelle che scrivono anche la chiave di idempotenza.
 */
final class PlatformAdminController extends Controller
{
    public function __construct(private readonly PlatformAdmins $admins) {}

    public function index(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->admins->all($this->admin($request))]);
    }

    public function store(StorePlatformAdminRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->admins->invite($request->string('email')->trim()->toString(), $this->admin($request))], 201);
    }

    public function resend(Request $request, string $userId): JsonResponse
    {
        return new JsonResponse(['data' => $this->admins->resend($userId, $this->admin($request))]);
    }

    /** GET e non POST: il link non deve finire nella cache delle risposte idempotenti. */
    public function link(Request $request, string $userId): JsonResponse
    {
        return new JsonResponse(['url' => $this->admins->link($userId, $this->admin($request))], 200, ['Cache-Control' => 'no-store']);
    }

    public function destroy(Request $request, string $userId): Response
    {
        $this->admins->remove($userId, $this->admin($request));

        return response()->noContent();
    }

    private function admin(Request $request): User
    {
        /** @var User $admin */
        $admin = $request->user();

        return $admin;
    }
}
