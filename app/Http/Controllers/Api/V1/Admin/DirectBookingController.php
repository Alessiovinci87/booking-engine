<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Inventory\DirectBooking\DirectBookingCard;
use App\Domain\Inventory\DirectBooking\DirectBookingLinks;
use App\Domain\Inventory\DirectBooking\QrMatrix;
use App\Domain\Inventory\DirectBooking\QrRenderer;
use App\Domain\Inventory\Enums\PropertyStatus;
use App\Domain\Inventory\Models\Property;
use App\Domain\Reservations\Enums\DirectSource;
use App\Domain\Tenancy\Enums\Locale;
use App\Domain\Tenancy\Exceptions\BusinessRuleViolation;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Pagina "Prenotazioni dirette" del pannello (10.1–10.5, ADR-0022): link della struttura per lingua e
 * provenienza, vista incorporata e script, QR (PNG/SVG) e cartoncino A6 (PDF) del link con `da=qr`.
 * Sola lettura; contenuto pubblico, nessun dato personale.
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

    /** QR del link con provenienza `qr`, in PNG o SVG, da scaricare. */
    public function qr(Request $request, string $property, string $format, TenantContext $tenants, QrRenderer $renderer): Response
    {
        [$model, $locale] = [Property::query()->findOrFail($property), self::locale($request)];
        $qr = QrMatrix::for(self::links($model, $tenants)->page($locale, DirectSource::QR));
        [$body, $type] = $format === 'svg' ? [$renderer->svg($qr), 'image/svg+xml'] : [$renderer->png($qr), 'image/png'];

        return self::download($body, $type, self::fileName('qr', $model, $locale).'.'.$format);
    }

    /** Cartoncino A6 da stampare, in italiano o in inglese. */
    public function card(Request $request, string $property, TenantContext $tenants, DirectBookingCard $card): Response
    {
        [$model, $locale] = [Property::query()->findOrFail($property), self::locale($request)];
        $qr = QrMatrix::for(self::links($model, $tenants)->page($locale, DirectSource::QR));

        return self::download($card->pdf($model, $qr, $locale), 'application/pdf', self::fileName('card', $model, $locale).'.pdf');
    }

    public static function links(Property $property, TenantContext $tenants): DirectBookingLinks
    {
        $slug = (string) Tenant::query()->whereKey($tenants->currentTenantId())->value('slug');

        return new DirectBookingLinks($slug, $property);
    }

    private static function locale(Request $request): Locale
    {
        $value = $request->query('locale', Locale::IT->value);

        return (is_string($value) ? Locale::tryFrom($value) : null) ?? throw BusinessRuleViolation::make(400, 'VALIDATION_FAILED');
    }

    private static function fileName(string $kind, Property $property, Locale $locale): string
    {
        return (string) __("direct_booking.files.{$kind}", ['property' => $property->slug, 'locale' => $locale->value], $locale->value);
    }

    private static function download(string $body, string $type, string $fileName): Response
    {
        return new Response($body, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
