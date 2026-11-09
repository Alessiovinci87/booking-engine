<?php

use App\Domain\Calendar\Enums\ChannelSource;
use App\Domain\Calendar\Http\FetchError;
use App\Domain\Calendar\Http\FetchFailed;
use App\Domain\Calendar\IcsFeedLifecycle;
use App\Domain\Calendar\Jobs\EvaluateSyncHealthJob;
use App\Domain\Calendar\SyncHealthService;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Enums\RefundStatus;
use App\Domain\Payments\Jobs\ReconcilePaymentsJob;
use App\Domain\Payments\Models\Refund;
use App\Domain\Reservations\CancellationRefund;
use App\Domain\Reservations\Enums\ReservationStatus;
use App\Domain\Reservations\Jobs\OccupancyReleaseJob;
use App\Domain\Tenancy\Exceptions\BusinessRuleViolation;
use App\Domain\Tenancy\Models\OutboxMessage;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * Verifica pre-pilota (punto 7): casi non felici dei criteri di accettazione che i test esistenti
 * non provavano fino in fondo. AC2: stesso UID in ogni feed dell'unità, letto via HTTP. AC4: email all'ospite e date di nuovo prenotabili; AC6 e AC7: date
 * dell'evento importato non prenotabili con conflitto aperto o calendario UNHEALTHY; AC14: limite delle
 * 24 h al minuto; I9: esito sconosciuto → stesso tentativo con la stessa chiave. Stripe simulato.
 */

beforeEach(function () {
    Carbon::setTestNow('2027-06-01 10:00:00');
    $this->sim = stripeSimulator();
});
afterEach(function () {
    resetStripeHttp();
    Carbon::setTestNow();
});

/** Esito di un nuovo checkout sulle date indicate: 'OK' o il codice d'errore. */
function checkoutOutcome(array $fx, string $stay): string
{
    try {
        startCheckout($fx, $stay);

        return 'OK';
    } catch (BusinessRuleViolation $e) {
        return $e->errorCode;
    }
}

function outboxTypesFor(array $fx, string $reservationId): array
{
    return inTenant($fx['tenant'], fn () => OutboxMessage::query()->where('payload->reservation_id', $reservationId)->pluck('type')->sort()->values()->all());
}

it('AC4: richiesta rifiutata → autorizzazione annullata, email all\'ospite, date di nuovo prenotabili', function () {
    $fx = bookableTenant('REQUEST');
    $reservation = stripeGuestPays($this, $this->sim, $fx, startCheckout($fx));
    expect(checkoutOutcome($fx, '[2027-07-10,2027-07-14)'))->toBe('DATES_UNAVAILABLE');

    inTenant($fx['tenant'], fn () => machine()->reject($reservation));

    expect(reloadReservation($fx, $reservation->id)->status)->toBe(ReservationStatus::REJECTED)
        ->and(latestPayment($fx, $reservation->id)->status)->toBe(PaymentStatus::AUTHORIZATION_CANCELLED)
        ->and(outboxTypesFor($fx, $reservation->id))->toContain('reservation.rejected')
        ->and($this->sim->http->requestsTo('post', '/v1/payment_intents/.+/capture'))->toBe([])
        ->and(checkoutOutcome($fx, '[2027-07-10,2027-07-14)'))->toBe('OK');
});

it('AC4: richiesta scaduta → email all\'ospite e al gestore, date di nuovo prenotabili', function () {
    $fx = bookableTenant('REQUEST');
    $reservation = stripeGuestPays($this, $this->sim, $fx, startCheckout($fx));

    Carbon::setTestNow('2027-06-01 22:00:01');
    OccupancyReleaseJob::dispatchSync($fx['tenant']);

    expect(reloadReservation($fx, $reservation->id)->status)->toBe(ReservationStatus::EXPIRED)
        ->and(outboxTypesFor($fx, $reservation->id))->toContain('reservation.approval_expired')->toContain('reservation.approval_expired_manager')
        ->and(checkoutOutcome($fx, '[2027-07-10,2027-07-14)'))->toBe('OK');
});

it('AC6: con un conflitto aperto anche le notti dell\'evento fuori dalla prenotazione restano non prenotabili', function () {
    $fx = bookableTenant('INSTANT');
    stripeGuestPays($this, $this->sim, $fx, startCheckout($fx, '[2027-07-10,2027-07-14)'));
    $cal = calendarOn($fx);
    syncWith($cal, otaIcs('booking', [['uid' => 'ota1@booking.com', 'in' => '2027-07-12', 'out' => '2027-07-20']]));

    expect(inTenant($fx['tenant'], fn () => DB::table('inventory_conflicts')->where('status', 'OPEN')->count()))->toBe(1)
        ->and(checkoutOutcome($fx, '[2027-07-14,2027-07-18)'))->toBe('DATES_UNAVAILABLE')
        ->and(checkoutOutcome($fx, '[2027-07-20,2027-07-24)'))->toBe('OK');
});

it('AC7: calendario UNHEALTHY → le date importate restano non prenotabili', function () {
    $fx = bookableTenant('INSTANT');
    $cal = calendarOn($fx);
    syncWith($cal, otaIcs('booking', [['uid' => 'ota2@booking.com', 'in' => '2027-08-01', 'out' => '2027-08-10']]));

    $cal['http']->responses[$cal['url']] = new FetchFailed(FetchError::TIMEOUT);
    $this->travel(181)->minutes();
    syncCalendar($cal);
    (new EvaluateSyncHealthJob($fx['tenant']))->handle(app(TenantContext::class), app(SyncHealthService::class));

    expect(freshCalendar($cal)->status->value)->toBe('UNHEALTHY')
        ->and(checkoutOutcome($fx, '[2027-08-02,2027-08-08)'))->toBe('DATES_UNAVAILABLE')
        ->and(checkoutOutcome($fx, '[2027-08-10,2027-08-16)'))->toBe('OK');
});

it('AC14: alle 23 h 59 la capture fallita occupa ancora le date; dopo le 24 h PAYMENT_FAILED e date libere', function () {
    $fx = bookableTenant('REQUEST');
    $reservation = stripeGuestPays($this, $this->sim, $fx, startCheckout($fx));
    $this->sim->declineNextCapture = 'card_declined';
    inTenant($fx['tenant'], fn () => machine()->approve($reservation));
    expect(reloadReservation($fx, $reservation->id)->status)->toBe(ReservationStatus::CAPTURE_FAILED);

    Carbon::setTestNow('2027-06-02 09:59:00');
    OccupancyReleaseJob::dispatchSync($fx['tenant']);
    expect(reloadReservation($fx, $reservation->id)->status)->toBe(ReservationStatus::CAPTURE_FAILED)
        ->and(checkoutOutcome($fx, '[2027-07-10,2027-07-14)'))->toBe('DATES_UNAVAILABLE');

    Carbon::setTestNow('2027-06-02 10:00:01');
    OccupancyReleaseJob::dispatchSync($fx['tenant']);
    expect(reloadReservation($fx, $reservation->id)->status)->toBe(ReservationStatus::PAYMENT_FAILED)
        ->and(checkoutOutcome($fx, '[2027-07-10,2027-07-14)'))->toBe('OK');
});

it('I9: rimborso con esito sconosciuto (500) → nuovo tentativo con la stessa chiave, un solo rimborso', function () {
    $fx = bookableTenant('INSTANT');
    $reservation = stripeGuestPays($this, $this->sim, $fx, startCheckout($fx));
    $this->sim->http->fail('post', '/v1/refunds', 500, 'api_error', times: 1);

    inTenant($fx['tenant'], fn () => machine()->cancel($reservation, CancellationRefund::for($reservation, null), null, null));
    $refund = inTenant($fx['tenant'], fn () => Refund::query()->sole());
    expect($refund->status)->not->toBe(RefundStatus::SUCCEEDED);

    // 05 "Riconciliazione": Refund PENDING da oltre 1 h → si rilegge (ricreandolo con la stessa chiave).
    Carbon::setTestNow('2027-06-01 11:05:00');
    ReconcilePaymentsJob::dispatchSync($fx['tenant']);

    $keys = array_column($this->sim->http->requestsTo('post', '/v1/refunds'), 'idempotency_key');
    expect(inTenant($fx['tenant'], fn () => Refund::query()->sole()->status))->toBe(RefundStatus::SUCCEEDED)
        ->and(array_unique($keys))->toBe(['refund:'.$refund->id])
        ->and(count($keys))->toBeGreaterThanOrEqual(2);
});

it('I9: annullo dell\'autorizzazione con esito sconosciuto (500) → ritentato con cancel:{payment_id}', function () {
    $fx = bookableTenant('REQUEST');
    $reservation = stripeGuestPays($this, $this->sim, $fx, startCheckout($fx));
    $payment = latestPayment($fx, $reservation->id);
    $this->sim->http->fail('post', '/v1/payment_intents/.+/cancel', 500, 'api_error', times: 1);

    inTenant($fx['tenant'], fn () => machine()->reject($reservation));
    Carbon::setTestNow('2027-06-01 10:10:00');
    ReconcilePaymentsJob::dispatchSync($fx['tenant']);

    $keys = array_column($this->sim->http->requestsTo('post', '/v1/payment_intents/.+/cancel'), 'idempotency_key');
    expect(latestPayment($fx, $reservation->id)->status)->toBe(PaymentStatus::AUTHORIZATION_CANCELLED)
        ->and(array_unique($keys))->toBe(['cancel:'.$payment->id])
        ->and(count($keys))->toBeGreaterThanOrEqual(2);
});

it('AC2: la prenotazione ha lo stesso UID in tutti i feed dell\'unità, letti via HTTP, dal checkout alla conferma', function () {
    $fx = bookableTenant('INSTANT');
    $tokens = inTenant($fx['tenant'], fn () => collect(ChannelSource::cases())->map(
        fn (ChannelSource $destination) => app(IcsFeedLifecycle::class)->create(Unit::query()->findOrFail($fx['unit']), $destination)->token_encrypted,
    )->all());
    $reservation = startCheckout($fx);
    $uid = inTenant($fx['tenant'], fn () => DB::table('inventory_occupancies')->where('reservation_id', $reservation->id)->value('ics_uid'));
    expect($uid)->toMatch('/^occ-[0-9a-f-]{36}@/');

    $uidsIn = function () use ($tokens): array {
        return array_map(function (string $token): array {
            preg_match_all('/^UID:(.+?)\r?$/m', $this->get("/ical/{$token}.ics")->assertOk()->getContent(), $m);

            return $m[1];
        }, $tokens);
    };

    foreach ($uidsIn() as $uids) {
        expect($uids)->toContain($uid);
    }

    stripeGuestPays($this, $this->sim, $fx, $reservation);
    expect(reloadReservation($fx, $reservation->id)->status)->toBe(ReservationStatus::CONFIRMED);

    foreach ($uidsIn() as $uids) {
        expect($uids)->toContain($uid)->and(array_count_values($uids)[$uid])->toBe(1);
    }
});
