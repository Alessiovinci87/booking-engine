<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;

/*
 * Verifica pre-pilota (8h): "oggi" per il check-in di un preventivo è quello del fuso della struttura,
 * come per la disponibilità (AvailabilityService: le notti prima di oggi non si vendono). Alle 00:30
 * di Roma in UTC è ancora il giorno prima: dalla decisione 5 della verifica il controller confronta il
 * check-in con "oggi" della struttura (PropertyClock) e rifiuta "ieri" con 400 VALIDATION_FAILED.
 */

afterEach(fn () => Carbon::setTestNow());

function quoteStore(object $test, array $fx, string $checkIn, string $checkOut): TestResponse
{
    return panelPost($test, '/api/v1/admin/quotes', [
        'unit_id' => $fx['unit'], 'check_in' => $checkIn, 'check_out' => $checkOut, 'adults' => 2,
    ]);
}

it('alle 00:30 di Roma rifiuta un check-in di ieri e accetta quello di oggi', function (string $utcNow, string $romeYesterday, string $romeToday) {
    Carbon::setTestNow(CarbonImmutable::parse($utcNow, 'UTC'));
    $fx = bookableTenant();
    signedInOwner($this, $fx['tenant']);

    // Soggiorni di 4 notti: il minimo dell'unità di prova è 3.
    quoteStore($this, $fx, $romeYesterday, CarbonImmutable::parse($romeYesterday)->addDays(4)->toDateString())
        ->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['check_in']]]]);

    $checkOut = CarbonImmutable::parse($romeToday)->addDays(4)->toDateString();
    quoteStore($this, $fx, $romeToday, $checkOut)->assertCreated();
})->with([
    'ora solare' => ['2026-11-09 23:30:00', '2026-11-09', '2026-11-10'],
    'ora legale' => ['2026-07-09 22:30:00', '2026-07-09', '2026-07-10'],
    'fine mese' => ['2026-11-30 23:30:00', '2026-11-30', '2026-12-01'],
    'bisestile' => ['2028-02-28 23:30:00', '2028-02-28', '2028-02-29'],
]);
