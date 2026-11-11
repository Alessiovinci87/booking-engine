<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domain\Inventory\PublicCatalog;
use App\Domain\Inventory\PublicTenantPage;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetGuestLocale;
use App\Http\Resources\Public\PublicTenantResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API della pagina del gestore (07, GET /public/{tenantSlug}; 11.5, ADR-0023 punto 6). Tenant dallo
 * slug (tenant:public); tenant non attivo o senza strutture pubblicate → 404.
 */
final class TenantPageController extends Controller
{
    public function show(Request $request, string $tenantSlug, PublicCatalog $catalog, PublicTenantPage $page, TenantContext $tenants): JsonResponse
    {
        $properties = $catalog->publishedProperties();

        if ($properties->isEmpty()) {
            abort(404);
        }

        $tenant = Tenant::query()->findOrFail($tenants->currentTenantId());

        return new JsonResponse(PublicTenantResource::make($tenant, $properties, $page, SetGuestLocale::of($request)));
    }
}
