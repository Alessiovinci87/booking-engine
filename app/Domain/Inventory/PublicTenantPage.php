<?php

namespace App\Domain\Inventory;

use App\Domain\Inventory\Models\Property;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Models\UnitPhoto;
use App\Domain\Pricing\Models\RatePlan;
use App\Domain\Pricing\Models\SeasonRule;
use Carbon\CarbonImmutable;

/**
 * Dati della pagina del gestore (11.5, ADR-0023 punto 6), dentro il contesto del tenant: per ogni
 * struttura pubblicata la prima foto della prima unità attiva e il "prezzo da".
 *
 * "Prezzo da": il minimo, tra le unità attive, del prezzo base per notte del piano attivo e dei prezzi
 * per notte delle stagioni non ancora finite (fine esclusa dopo oggi, nel fuso della struttura). Pulizie
 * e supplementi esclusi; centesimi interi; null se nessuna unità ha un prezzo.
 */
final class PublicTenantPage
{
    public function __construct(private readonly PublicCatalog $catalog) {}

    public function priceFromCents(Property $property): ?int
    {
        $plans = RatePlan::query()->where('active', true)->whereIn('unit_id', $this->activeUnitIds($property));
        $base = (clone $plans)->min('base_nightly_cents');

        $today = CarbonImmutable::now($property->timezone)->toDateString();
        $season = SeasonRule::query()
            ->whereIn('rate_plan_id', (clone $plans)->select('id'))
            ->whereRaw('upper(date_range) > ?::date', [$today])
            ->min('nightly_cents');

        $prices = array_filter([$base, $season], fn (mixed $value): bool => $value !== null);

        return $prices === [] ? null : (int) min($prices);
    }

    /** Copertina della prima unità attiva (ordine dell'elenco pubblico), se ha foto. */
    public function coverPhoto(Property $property): ?UnitPhoto
    {
        $unit = $this->catalog->units($property)->first();

        return $unit === null ? null : UnitPhoto::query()->where('unit_id', $unit->id)->orderBy('position')->first();
    }

    /** @return list<string> */
    private function activeUnitIds(Property $property): array
    {
        return array_values($this->catalog->units($property)->map(fn (Unit $unit): string => $unit->id)->all());
    }
}
