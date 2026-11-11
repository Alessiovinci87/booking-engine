<?php

namespace App\Http\Controllers\Api\V1\Admin\Platform;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMember;
use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\Platform\PlatformClient;
use App\Domain\Tenancy\Platform\PlatformClients;
use App\Domain\Tenancy\Platform\TenantInvitations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Platform\StorePlatformClientRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pagina "Clienti" dell'area della piattaforma (11.2, ADR-0023; 07 /admin/platform/clients): elenco con
 * lo stato di ogni cliente, dettaglio, controllo dello slug e "Nuovo cliente". Il cliente si identifica
 * con lo slug nel percorso (ADR-0023 punto 3). Nessun dato degli ospiti.
 */
final class PlatformClientController extends Controller
{
    public function __construct(private readonly PlatformClients $clients) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(['data' => array_map(static fn (PlatformClient $c): array => $c->toArray(), $this->clients->all())]);
    }

    public function show(string $slug): JsonResponse
    {
        $client = $this->clients->find($slug) ?? abort(404);

        return new JsonResponse(['data' => $client->toArray()]);
    }

    public function slugAvailability(Request $request): JsonResponse
    {
        $slug = $request->string('slug')->toString();

        return new JsonResponse(['slug' => $slug, ...$this->clients->slugCheck($slug)]);
    }

    /** Cliente, gestore e invito nella stessa transazione (ADR-0023 punto 4). */
    public function store(StorePlatformClientRequest $request, TenantInvitations $invitations): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $client = $this->clients->create(
            $request->string('name')->trim()->toString(),
            $request->string('owner_email')->trim()->toString(),
            $request->string('slug')->toString(),
            $admin,
            function (Tenant $tenant, User $owner, TenantMember $member) use ($invitations, $admin): void {
                $invitations->issue($member->id, $owner->id, $admin);
            },
        );

        return new JsonResponse(['data' => $client->toArray()], 201);
    }
}
