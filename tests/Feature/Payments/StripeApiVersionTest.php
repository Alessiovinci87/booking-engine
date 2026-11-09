<?php

use App\Domain\Payments\Stripe\StripeClientFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

/*
 * ADR-0012 punto 25 — La versione dell'API Stripe è fissata in config e non segue la libreria.
 * Cambiarla richiede una verifica dedicata (suite Stripe/* ed E2E m4-stripe-checkout): questo test
 * fallisce se la versione non è quella verificata o se il client torna a usare ApiVersion::CURRENT.
 */

beforeEach(function () {
    Carbon::setTestNow('2027-06-01 10:00:00');
    $this->sim = stripeSimulator();
});
afterEach(function () {
    resetStripeHttp();
    Carbon::setTestNow();
});

it('fissa la versione verificata dell\'API Stripe in config', function () {
    expect(config('services.stripe.api_version'))->toBe('2026-09-30.endive')
        ->and(config('services.stripe.api_version'))->toMatch(StripeClientFactory::API_VERSION_PATTERN);
});

it('manda la versione fissata in ogni chiamata a Stripe', function () {
    $fx = bookableTenant('INSTANT');
    startCheckout($fx);

    $requests = $this->sim->http->requests;

    expect($requests)->not->toBeEmpty();
    foreach ($requests as $request) {
        expect($request['stripe_version'])->toBe('2026-09-30.endive');
    }
});

it('rifiuta un client senza versione fissata', function (?string $version) {
    expect(fn () => (new StripeClientFactory('sk_test_simulated', $version))->client())
        ->toThrow(LogicException::class);
})->with([null, '', 'latest', 'endive']);

it('non usa la versione della libreria nel codice applicativo', function () {
    $offending = collect(File::allFiles(app_path()))
        ->filter(fn (SplFileInfo $file): bool => str_contains((string) file_get_contents($file->getPathname()), 'ApiVersion::CURRENT'))
        ->map(fn (SplFileInfo $file): string => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offending)->toBe([]);
});
