<?php

namespace App\Http\Resources\Public;

use App\Domain\Inventory\Models\Property;
use App\Domain\Inventory\PublicTenantPage;
use App\Domain\Pricing\Money;
use App\Domain\Tenancy\Enums\Locale;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Resources\Admin\UnitPhotoResource;
use Illuminate\Database\Eloquent\Collection;

/**
 * Pagina del gestore (07, GET /public/{tenantSlug}; 11.5, ADR-0023 punto 6): nome dell'attività e
 * strutture pubblicate con nome nella lingua richiesta (ripiego come la pagina della struttura),
 * località, copertina e "prezzo da", ordinate per nome mostrato.
 *
 * Solo dati pubblici: niente identificativi del tenant, stati interni o dati degli ospiti.
 */
final class PublicTenantResource
{
    /**
     * @param  Collection<int, Property>  $properties
     * @return array<string, mixed>
     */
    public static function make(Tenant $tenant, Collection $properties, PublicTenantPage $page, Locale $locale): array
    {
        $properties->load('translations');

        $items = $properties->map(function (Property $property) use ($page, $locale): array {
            $photo = $page->coverPhoto($property);
            $price = $page->priceFromCents($property);

            return [
                'slug' => $property->slug,
                'name' => PublicPropertyResource::texts($property->translations, $property->name, $locale)['name'],
                'locality' => [
                    'city' => $property->city,
                    'province' => $property->province,
                ],
                'photo' => $photo === null ? null : UnitPhotoResource::make($photo)->resolve(),
                'price_from' => $price === null ? null : Money::json($price),
            ];
        })->sortBy(fn (array $item): string => mb_strtolower($item['name']))->values()->all();

        return [
            'slug' => $tenant->slug,
            'name' => $tenant->name,
            'locale' => $locale->value,
            'properties' => $items,
        ];
    }
}
