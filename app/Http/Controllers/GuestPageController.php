<?php

namespace App\Http\Controllers;

use App\Domain\Inventory\PublicCatalog;
use App\Domain\Reservations\Enums\DirectSource;
use App\Domain\Tenancy\Enums\Locale;
use App\Domain\Tenancy\PublicSlugTenantResolver;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Pagina ospite (SPA) e vista embed (08, ADR-0009):
 *
 * - /p/{t}/{p}: pagina normale, non incorporabile (`frame-ancestors 'none'`);
 * - /p/{t} e /e/{t}: pagina del gestore con tutte le strutture pubblicate (11.5, ADR-0023), con redirect
 *   alla struttura se è una sola;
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

    /** Pagina del gestore /p/{t} (11.5, ADR-0023 punto 6). */
    public function tenantPage(Request $request, string $tenantSlug, PublicSlugTenantResolver $resolver, TenantContext $tenants, PublicCatalog $catalog): View|RedirectResponse
    {
        return self::tenant($request, 'p', $tenantSlug, $resolver, $tenants, $catalog) ?? view('guest', ['embed' => false]);
    }

    /** Vista incorporabile della pagina del gestore /e/{t}. */
    public function tenantEmbed(Request $request, string $tenantSlug, PublicSlugTenantResolver $resolver, TenantContext $tenants, PublicCatalog $catalog): View|RedirectResponse
    {
        return self::tenant($request, 'e', $tenantSlug, $resolver, $tenants, $catalog) ?? view('guest', ['embed' => true]);
    }

    /**
     * Tenant inesistente, non attivo o senza strutture pubblicate → 404. Con una sola struttura, redirect
     * 302 alla sua pagina con gli stessi `lang` e `da` (solo valori ammessi); altrimenti null (la SPA).
     */
    private static function tenant(Request $request, string $prefix, string $tenantSlug, PublicSlugTenantResolver $resolver, TenantContext $tenants, PublicCatalog $catalog): ?RedirectResponse
    {
        $tenantId = $resolver->resolve($request) ?? abort(404);
        $properties = $tenants->run($tenantId, fn () => $catalog->publishedProperties());

        if ($properties->isEmpty()) {
            abort(404);
        }

        if ($properties->count() > 1) {
            return null;
        }

        $query = array_filter([
            'lang' => Locale::tryFrom((string) $request->query('lang'))?->value,
            'da' => DirectSource::tryFrom((string) $request->query('da'))?->value,
        ], fn (?string $value): bool => $value !== null);

        return new RedirectResponse("/{$prefix}/{$tenantSlug}/{$properties->first()->slug}".($query === [] ? '' : '?'.http_build_query($query)), 302);
    }
}
