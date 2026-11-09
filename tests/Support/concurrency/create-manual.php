<?php

/*
 * Processo figlio: prenotazione manuale del gestore (T2, ReservationStateMachine::createManual) sulle
 * stesse notti, come POST /admin/reservations.
 * Argomenti: start, tenant, unità, check-in, check-out.
 */

use App\Domain\Inventory\Models\Unit;
use App\Domain\Pricing\Calculator\PriceRequest;
use App\Domain\Pricing\PriceQuoteService;
use App\Domain\Reservations\Enums\ReservationChannel;
use App\Domain\Reservations\GuestDetails;
use App\Domain\Reservations\NewReservation;
use App\Domain\Reservations\StateMachines\ReservationStateMachine;
use App\Domain\Reservations\StayRange;
use App\Domain\Tenancy\Enums\Locale;
use App\Domain\Tenancy\Exceptions\BusinessRuleViolation;
use App\Domain\Tenancy\TenantContext;

require __DIR__.'/bootstrap.php';

[, , $tenant, $unit, $checkIn, $checkOut] = $argv;

waitForStart($argv);

try {
    $reservation = app(TenantContext::class)->run($tenant, function () use ($unit, $checkIn, $checkOut) {
        $model = Unit::query()->findOrFail($unit);
        $stay = StayRange::of($checkIn, $checkOut);
        $price = app(PriceQuoteService::class)->quote($model, new PriceRequest($stay, 2, 0, 0, false));

        return app(ReservationStateMachine::class)->createManual(
            new NewReservation($model, $stay, 2, 0, new GuestDetails('Gestore', 'Telefono', 'telefono@example.test', '+39 000', 'IT', Locale::IT), ReservationChannel::MANUAL, $price),
            null, null,
        )->reservation;
    });

    report(['ok' => true, 'id' => $reservation->id]);
} catch (BusinessRuleViolation $e) {
    report(['ok' => false, 'code' => $e->errorCode]);
} catch (Throwable $e) {
    report(['ok' => false, 'code' => 'EXCEPTION', 'message' => $e::class.': '.mb_substr($e->getMessage(), 0, 300)]);
}
