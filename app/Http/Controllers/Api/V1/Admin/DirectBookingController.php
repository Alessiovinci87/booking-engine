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
 *
 * Gli endpoint `tenant*` fanno lo stesso per la pagina del gestore con tutte le strutture (/p/{t},
 * 11.5, ADR-0023): il cartoncino porta il nome dell'attività.
 */
final class DirectBookingController extends Controller
{
    public function show(string $property, TenantContext $tenants): JsonResponse
    {
        $model = Property::query()->findOrFail($property);

        return new JsonResponse(['data' => [
            'property_id' => $model->id,
            'property_name' => $model->name,
            'published' => $model->status === PropertyStatus::PUBLISHED,
            ...self::linkSet(self::links($model, $tenants)),
        ]]);
    }

    /** @return array{sources: list<string>, links: array<string, array<string, string>>, embed: array<string, string>} */
    private static function linkSet(DirectBookingLinks $links): array
    {
        $pages = [];

        foreach (Locale::cases() as $locale) {
            $pages[$locale->value] = ['plain' => $links->page($locale)];

            foreach (DirectSource::cases() as $source) {
                $pages[$locale->value][$source->value] = $links->page($locale, $source);
            }
        }

        return [
            'sources' => DirectSource::values(),
            'links' => $pages,
            'embed' => [
                'it' => $links->embed(Locale::IT, DirectSource::SITO),
                'en' => $links->embed(Locale::EN, DirectSource::SITO),
                'script' => $links->embedScript(),
            ],
        ];
    }

    /** Link della pagina del gestore (11.5): stesse voci di show, con il numero di strutture pubblicate. */
    public function tenant(TenantContext $tenants): JsonResponse
    {
        $tenant = Tenant::query()->findOrFail($tenants->currentTenantId());
        $links = new DirectBookingLinks($tenant->slug, null);

        return new JsonResponse(['data' => [
            'tenant_name' => $tenant->name,
            'published_count' => Property::query()->where('status', PropertyStatus::PUBLISHED->value)->count(),
            ...self::linkSet($links),
        ]]);
    }

    public function tenantQr(Request $request, string $format, TenantContext $tenants, QrRenderer $renderer): Response
    {
        $tenant = Tenant::query()->findOrFail($tenants->currentTenantId());
        $locale = self::locale($request);
        $qr = QrMatrix::for((new DirectBookingLinks($tenant->slug, null))->page($locale, DirectSource::QR));
        [$body, $type] = $format === 'svg' ? [$renderer->svg($qr), 'image/svg+xml'] : [$renderer->png($qr), 'image/png'];

        return self::download($body, $type, self::fileNameFor('qr', $tenant->slug, $locale).'.'.$format);
    }

    public function tenantCard(Request $request, TenantContext $tenants, DirectBookingCard $card): Response
    {
        $tenant = Tenant::query()->findOrFail($tenants->currentTenantId());
        $locale = self::locale($request);
        $qr = QrMatrix::for((new DirectBookingLinks($tenant->slug, null))->page($locale, DirectSource::QR));

        return self::download($card->tenantPdf($tenant->name, $qr, $locale), 'application/pdf', self::fileNameFor('card', $tenant->slug, $locale).'.pdf');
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
        return self::fileNameFor($kind, $property->slug, $locale);
    }

    private static function fileNameFor(string $kind, string $slug, Locale $locale): string
    {
        return (string) __("direct_booking.files.{$kind}", ['property' => $slug, 'locale' => $locale->value], $locale->value);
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
