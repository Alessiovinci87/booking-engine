<?php

namespace App\Http\Controllers;

use App\Domain\Inventory\PublicCatalog;
use App\Domain\Tenancy\PublicSlugTenantResolver;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Pagina ospite (SPA) e vista embed (08, ADR-0009):
 *
 * - /p/{t}/{p}: pagina normale, non incorporabile (`frame-ancestors 'none'`);
 * - /e/{t}/{p}: stessa SPA da incorporare in un iframe in qualsiasi sito (`frame-ancestors *`,
 *   ADR-0022, impostato da SecurityHeaders per la superficie `embed`). Struttura inesistente o non
 *   pubblicata → 404. Nessun cookie di sessione (rotta senza sessione) e pagamento sempre top-level
 *   (la SPA lo apre fuori dall'iframe).
 */
final class GuestPageController extends Controller
{
    public function page(): View
    {
        return view('guest', ['embed' => false]);
    }

    public function embed(Request $request, string $tenantSlug, string $propertySlug, PublicSlugTenantResolver $resolver, TenantContext $tenants, PublicCatalog $catalog): View
    {
        $tenantId = $resolver->resolve($request) ?? abort(404);
        $tenants->run($tenantId, fn () => $catalog->property($propertySlug));

        return view('guest', ['embed' => true]);
    }
}
