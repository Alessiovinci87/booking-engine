<?php

namespace App\Http\Controllers\Api\V1\Admin\Platform;

use App\Domain\Privacy\DpaService;
use App\Domain\Tenancy\Platform\PlatformClients;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Registrazione del DPA dalla pagina del cliente (11.4, ADR-0023 punto 5): stessa logica di `tenant:dpa`
 * (DpaService::record, audit `tenant.dpa_recorded` con l'amministratore come autore), nel contesto del
 * tenant dello slug. Versione 1–50 caratteri, data della firma non nel futuro.
 */
final class PlatformDpaController extends Controller
{
    public function __invoke(Request $request, string $slug, PlatformClients $clients, TenantContext $tenantContext, DpaService $dpa): JsonResponse
    {
        $client = $clients->find($slug) ?? abort(404);

        $request->merge(['version' => trim($request->string('version')->toString())]);
        $request->validate([
            'version' => ['required', 'string', 'max:50'],
            'signed_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $signedAt = CarbonImmutable::createFromFormat('!Y-m-d', $request->string('signed_at')->toString(), 'UTC');

        if (! $signedAt instanceof CarbonImmutable) {
            abort(400);
        }

        $tenantContext->run($client->tenantId, fn () => $dpa->record($request->string('version')->toString(), $signedAt));

        return new JsonResponse(['data' => ($clients->find($slug) ?? abort(404))->toArray()]);
    }
}
