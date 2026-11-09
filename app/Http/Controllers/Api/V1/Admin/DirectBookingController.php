<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Inventory\DirectBooking\DirectBookingLinks;
use App\Domain\Inventory\Enums\PropertyStatus;
use App\Domain\Inventory\Models\Property;
use App\Domain\Reservations\Enums\DirectSource;
use App\Domain\Tenancy\Enums\Locale;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Pagina "Prenotazioni dirette" del pannello (10.1–10.5, ADR-0022): link della struttura per lingua e
 * provenienza, vista incorporata e script. Sola lettura; contenuto pubblico, nessun dato personale.
 */
final class DirectBookingController extends Controller
{
    public function show(string $property, TenantContext $tenants): JsonResponse
    {
        $model = Property::query()->findOrFail($property);
        $links = self::links($model, $tenants);
        $pages = [];

        foreach (Locale::cases() as $locale) {
            $pages[$locale->value] = ['plain' => $links->page($locale)];

            foreach (DirectSource::cases() as $source) {
                $pages[$locale->value][$source->value] = $links->page($locale, $source);
            }
        }

        return new JsonResponse(['data' => [
            'property_id' => $model->id,
            'property_name' => $model->name,
            'published' => $model->status === PropertyStatus::PUBLISHED,
            'sources' => DirectSource::values(),
            'links' => $pages,
            'embed' => [
                'it' => $links->embed(Locale::IT, DirectSource::SITO),
                'en' => $links->embed(Locale::EN, DirectSource::SITO),
                'script' => $links->embedScript(),
            ],
        ]]);
    }

    public static function links(Property $property, TenantContext $tenants): DirectBookingLinks
    {
        $slug = (string) Tenant::query()->whereKey($tenants->currentTenantId())->value('slug');

        return new DirectBookingLinks($slug, $property);
    }
}
