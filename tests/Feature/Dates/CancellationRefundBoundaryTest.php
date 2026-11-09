<?php

use App\Domain\Reservations\CancellationRefund;
use App\Domain\Reservations\Models\Reservation;
use App\Domain\Reservations\StayRange;
use Carbon\CarbonImmutable;

/*
 * Verifica pre-pilota (AC9, 8h): FLEXIBLE_7D rimborsa il 100% dell'incassato online se la cancellazione
 * avviene entro le 00:00 del giorno di arrivo meno 7 giorni di calendario, nel fuso della struttura (05,
 * "Cancellazioni e rimborsi"); dopo, 0. NON_REFUNDABLE sempre 0. Limiti esatti al secondo, ora legale,
 * fine mese, anno bisestile e una struttura fuori dall'Italia.
 */

function policyReservation(string $checkIn, string $code = 'FLEXIBLE_7D', string $timezone = 'Europe/Rome'): Reservation
{
    $reservation = new Reservation;
    $reservation->stay = StayRange::of($checkIn, CarbonImmutable::parse($checkIn)->addDays(3)->toDateString());
    $reservation->cancellation_policy_snapshot = ['code' => $code, 'timezone' => $timezone];

    return $reservation;
}

it('FLEXIBLE_7D: 100% fino al limite incluso, 0 un secondo dopo', function (string $checkIn, string $timezone, string $limitUtc) {
    $reservation = policyReservation($checkIn, timezone: $timezone);
    $limit = CarbonImmutable::parse($limitUtc, 'UTC');

    expect(CancellationRefund::proposed($reservation, 30000, $limit->subDays(3)))->toBe(30000)
        ->and(CancellationRefund::proposed($reservation, 30000, $limit))->toBe(30000)
        ->and(CancellationRefund::proposed($reservation, 30000, $limit->addSecond()))->toBe(0)
        ->and(CancellationRefund::proposed($reservation, 30000, CarbonImmutable::parse($checkIn, $timezone)))->toBe(0);
})->with([
    // 7 giorni prima delle 00:00 del 2026-11-20 a Roma (ora solare, UTC+1).
    'ora solare' => ['2026-11-20', 'Europe/Rome', '2026-11-12 23:00:00'],
    // Arrivo in ora legale (UTC+2), limite ancora in ora legale.
    'ora legale' => ['2027-07-10', 'Europe/Rome', '2027-07-02 22:00:00'],
    // Arrivo il 2027-04-02 (dopo il cambio del 28 marzo): limite il 26 marzo alle 00:00 in ora solare.
    // 7 giorni di calendario, non 168 ore: con 168 ore il limite sarebbe le 22:00 UTC.
    'a cavallo del cambio dell\'ora' => ['2027-04-02', 'Europe/Rome', '2027-03-25 23:00:00'],
    'ritorno all\'ora solare' => ['2026-10-30', 'Europe/Rome', '2026-10-22 22:00:00'],
    'fine mese' => ['2026-12-07', 'Europe/Rome', '2026-11-29 23:00:00'],
    'anno bisestile' => ['2028-03-07', 'Europe/Rome', '2028-02-28 23:00:00'],
    'struttura a New York' => ['2027-07-10', 'America/New_York', '2027-07-03 04:00:00'],
]);

it('il limite è nel fuso della struttura: alle 23:30 UTC (00:30 a Roma) del giorno limite è già tardi', function () {
    $reservation = policyReservation('2026-11-20');

    // 2026-11-12 23:30 UTC = 2026-11-13 00:30 a Roma: oltre il limite.
    expect(CancellationRefund::proposed($reservation, 30000, CarbonImmutable::parse('2026-11-12 23:30:00', 'UTC')))->toBe(0)
        // 2026-11-12 22:59 UTC = 23:59 a Roma: ancora in tempo.
        ->and(CancellationRefund::proposed($reservation, 30000, CarbonImmutable::parse('2026-11-12 22:59:59', 'UTC')))->toBe(30000);
});

it('NON_REFUNDABLE e politica sconosciuta: rimborso proposto 0 anche molto prima dell\'arrivo', function (string $code) {
    $reservation = policyReservation('2027-07-10', $code);

    expect(CancellationRefund::proposed($reservation, 30000, CarbonImmutable::parse('2027-01-01 00:00:00', 'UTC')))->toBe(0);
})->with(['NON_REFUNDABLE', 'SCONOSCIUTA']);
