<?php

namespace App\Domain\Inventory\DirectBooking;

use App\Domain\Inventory\Models\Property;
use App\Domain\Reservations\Enums\DirectSource;
use App\Domain\Tenancy\Enums\Locale;

/**
 * Link della pagina "Prenotazioni dirette" (10.1–10.5, ADR-0022): pagina della struttura con lingua
 * (`lang`) e provenienza (`da`) facoltative, vista incorporata e script dell'altezza. I link contengono
 * solo slug, lingua e provenienza: mai dati dell'ospite.
 */
final readonly class DirectBookingLinks
{
    private string $base;

    public function __construct(private string $tenantSlug, private Property $property, ?string $appUrl = null)
    {
        $this->base = rtrim($appUrl ?? (string) config('app.url'), '/');
    }

    /** Pagina ospite della struttura (/p/…). */
    public function page(?Locale $locale = null, ?DirectSource $source = null): string
    {
        return $this->base."/p/{$this->tenantSlug}/{$this->property->slug}".self::query($locale, $source);
    }

    /** Vista incorporabile (/e/…) per l'iframe. */
    public function embed(?Locale $locale = null, ?DirectSource $source = null): string
    {
        return $this->base."/e/{$this->tenantSlug}/{$this->property->slug}".self::query($locale, $source);
    }

    /** Script che adatta l'altezza dell'iframe (public/embed.js). */
    public function embedScript(): string
    {
        return $this->base.'/embed.js';
    }

    public function appOrigin(): string
    {
        $parts = parse_url($this->base);

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    private static function query(?Locale $locale, ?DirectSource $source): string
    {
        $query = array_filter(['lang' => $locale?->value, 'da' => $source?->value], fn (?string $v): bool => $v !== null);

        return $query === [] ? '' : '?'.http_build_query($query);
    }
}
