<?php

use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Enums\RefundStatus;
use App\Domain\Payments\Gateway\RefundResultStatus;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\RefundService;
use App\Domain\Reservations\CancellationRefund;
use App\Domain\Tenancy\Models\OutboxMessage;

/*
 * AC19 e ADR-0012 punto 23 con Stripe in modalità test: pm_card_refundFail (carta 4000 0000 0000
 * 5126) rende il rimborso fallito in modo asincrono. Stripe documenta che il rimborso può risultare
 * prima "succeeded" e poi "failed": il test copre entrambi i percorsi.
 * - Rimborso ancora PENDING alla rilettura: FAILED con nuovo tentativo programmato (05).
 * - Rimborso già SUCCEEDED: l'evento sul rimborso, riletto via API, lo porta a FAILED (SUCCEEDED →
 *   FAILED solo su comunicazione di Stripe), senza tentativi automatici, con allerta ed email al
 *   gestore e nessuna email nuova all'ospite.
 *
 * Test lento (ADR-0012 punto 26): Stripe porta il rimborso a failed dopo un tempo variabile, osservato
 * da 2 a oltre 6 minuti in sandbox. Si attende fino a 15 minuti controllando ogni 10 secondi, senza
 * skip: allo scadere il test fallisce. Fa parte del gruppo stripe-slow e gira solo con
 * STRIPE_SLOW_TESTS=1 (oltre a STRIPE_LIVE_TESTS=1).
 */

beforeEach(function () {
    $this->account = liveStripe();
    liveStripeSlow();
});

it('rimborso fallito su Stripe → FAILED (da PENDING con nuovo tentativo, da SUCCEEDED con allerta al gestore)', function () {
    $fx = liveTenant($this->account, 'INSTANT');
    $reservation = startCheckout($fx);
    livePay($fx, $reservation, 'pm_card_refundFail');
    $confirmed = reloadReservation($fx, $reservation->id);

    inTenant($fx['tenant'], fn () => machine()->cancel($confirmed, CancellationRefund::for($confirmed, null), null, null));
    $refund = inTenant($fx['tenant'], fn () => Refund::query()->sole());
    $initial = $refund->status;
    expect($initial)->toBeIn([RefundStatus::PENDING, RefundStatus::SUCCEEDED]);

    // Stripe porta il rimborso a failed con un evento separato (refund.failed e charge.refund.updated),
    // in sandbox da 2 a oltre 6 minuti dopo la creazione: si aspetta fino a 15 minuti, controllando ogni 10 s.
    $stripeRefundId = (string) $refund->stripe_refund_id;
    $failureEvents = fn (): array => collect(liveStripeClient()->events->all(
        ['types' => ['refund.failed', 'charge.refund.updated'], 'limit' => 100],
        ['stripe_account' => $fx['account']],
    )->data)->filter(fn ($e): bool => $e->data->object->id === $stripeRefundId)
        ->map(fn ($e): string => $e->type.':'.$e->data->object->status)->values()->all();
    $started = time();

    $deadline = time() + 15 * 60;
    do {
        $state = liveGateway()->retrieveRefund($fx['account'], $stripeRefundId);
        if ($state->status === RefundResultStatus::FAILED
            && array_diff(['refund.failed:failed', 'charge.refund.updated:failed'], $failureEvents()) === []) {
            break;
        }
        sleep(10);
    } while (time() < $deadline);

    $events = $failureEvents();
    fwrite(STDERR, PHP_EOL.sprintf('[stripe-slow] rimborso %s: stato %s dopo %d s', $stripeRefundId, $state->status->value, time() - $started).PHP_EOL);
    expect($state->status)->toBe(RefundResultStatus::FAILED, 'Rimborso '.$stripeRefundId.' ancora '.$state->status->value.' dopo 15 minuti; eventi: '.implode(', ', $events))
        ->and($events)->toContain('refund.failed:failed', 'charge.refund.updated:failed');

    // Come StripeEventProcessor per refund.updated / refund.failed: rilettura via API.
    app(RefundService::class)->reconcile($fx['tenant'], $refund->id, $refund->stripe_refund_id, allowReversal: true);

    $current = inTenant($fx['tenant'], fn () => Refund::query()->sole());
    $outbox = fn (string $type): int => inTenant($fx['tenant'], fn () => OutboxMessage::query()->where('type', $type)->count());
    expect($current->status)->toBe(RefundStatus::FAILED);

    if ($initial === RefundStatus::SUCCEEDED) {
        expect($current->next_attempt_at)->toBeNull()
            ->and($outbox('reservation.refund_reversed'))->toBe(1)
            ->and($outbox('reservation.refund_completed'))->toBe(1)
            ->and(latestPayment($fx, $reservation->id)->status)->toBe(PaymentStatus::SUCCEEDED);
    } else {
        expect($current->next_attempt_at)->not->toBeNull()
            ->and($outbox('reservation.refund_completed'))->toBe(0);
    }
})->group('stripe-slow');
