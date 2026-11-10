<?php

namespace Database\Seeders;

use App\Domain\Inventory\Enums\BookingMode;
use App\Domain\Inventory\Models\Property;
use App\Domain\Inventory\Models\PropertyTranslation;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Inventory\Models\UnitTranslation;
use App\Domain\Inventory\PropertySetupService;
use App\Domain\Pricing\Models\RatePlan;
use App\Domain\Reservations\Enums\CancellationPolicyCode;
use App\Domain\Reservations\Models\CancellationPolicy;
use App\Domain\Tenancy\Enums\Locale;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Seconda struttura del tenant demo (11.5, ADR-0023): "Casa Demo Stintino", una sola unità senza
 * prenotazioni, pubblicata se i pagamenti sono simulati. Serve alla pagina del gestore con più
 * strutture (/p/demo-alghero) nella dimostrazione di M11 e nell'E2E p11.
 *
 * È separata da DemoSeeder perché gli E2E precedenti contano unità, calendari e feed della demo con
 * una sola struttura: la lancia solo chi la vuole (`db:seed --class=DemoSecondPropertySeeder`), dopo
 * DemoSeeder. Se la struttura c'è già non fa niente. Dati inventati, nessuna chiamata esterna.
 */
final class DemoSecondPropertySeeder extends Seeder
{
    public const PROPERTY_SLUG = 'casa-demo-stintino';

    public function run(TenantContext $tenantContext): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Il seeder demo non gira in produzione.');
        }

        $tenantId = DB::selectOne('select app_tenant_by_slug(?) as id', [DemoSeeder::TENANT_SLUG])?->id;

        if ($tenantId === null) {
            throw new RuntimeException('Prima DemoSeeder: il tenant demo non esiste.');
        }

        $tenantContext->run((string) $tenantId, function (): void {
            if (Property::query()->where('slug', self::PROPERTY_SLUG)->exists()) {
                return;
            }

            $property = $this->property();
            $this->unit($property);

            if (DemoSeeder::simulatedPayments()) {
                app(PropertySetupService::class)->publish($property->refresh());
            }
        });
    }

    private function property(): Property
    {
        $property = new Property;
        $property->forceFill([
            'name' => 'Casa Demo Stintino',
            'slug' => self::PROPERTY_SLUG,
            'address_line1' => 'Via Inventata 2',
            'postal_code' => '07040',
            'city' => 'Stintino',
            'province' => 'SS',
            'country_code' => 'IT',
            'timezone' => DemoSeeder::TIMEZONE,
            'contact_email' => 'info.demo@example.test',
            'privacy_policy_url' => 'https://demo.example.test/privacy',
            'terms_url' => 'https://demo.example.test/condizioni',
            'checkin_time' => '16:00',
            'checkout_time' => '10:00',
        ])->save();

        $translations = [
            Locale::IT->value => ['Casa Demo Stintino', 'Seconda struttura dimostrativa con dati inventati, vicino alla spiaggia della Pelosa.'],
            Locale::EN->value => ['Casa Demo Stintino', 'Second demo property with made-up data, close to La Pelosa beach.'],
        ];

        foreach ($translations as $locale => [$name, $description]) {
            (new PropertyTranslation)->forceFill([
                'property_id' => $property->id,
                'locale' => $locale,
                'name' => $name,
                'description' => $description,
            ])->save();
        }

        $policy = new CancellationPolicy;
        $policy->forceFill(['property_id' => $property->id, 'code' => CancellationPolicyCode::FLEXIBLE_7D])->save();
        $property->forceFill(['default_cancellation_policy_id' => $policy->id])->save();

        return $property;
    }

    private function unit(Property $property): void
    {
        $unit = new Unit;
        $unit->forceFill([
            'property_id' => $property->id,
            'name' => 'Monolocale Pelosa',
            'booking_mode' => BookingMode::INSTANT,
            'base_occupancy' => 2,
            'max_occupancy' => 2,
            'min_nights' => 2,
            'cleaning_fee_cents' => 3500,
            'extra_guest_fee_cents' => 0,
        ])->save();

        $names = [
            Locale::IT->value => ['Monolocale Pelosa', 'Monolocale per due con patio, a dieci minuti a piedi dal mare.'],
            Locale::EN->value => ['Pelosa Studio', 'Studio for two with a patio, a ten-minute walk from the sea.'],
        ];

        foreach ($names as $locale => [$name, $description]) {
            (new UnitTranslation)->forceFill([
                'unit_id' => $unit->id,
                'locale' => $locale,
                'name' => $name,
                'description' => $description,
            ])->save();
        }

        (new RatePlan)->forceFill([
            'unit_id' => $unit->id,
            'name' => 'Tariffa base',
            'base_nightly_cents' => 7800,
            'currency' => 'EUR',
        ])->save();
    }
}
