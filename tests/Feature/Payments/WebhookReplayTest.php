<?php

use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Models\PaymentEvent;
use App\Domain\Payments\Models\WebhookEvent;
use App\Domain\Reservations\Enums\ReservationStatus;
use App\Domain\Tenancy\Models\OutboxMessage;
use Illuminate\Support\Carbon;

/*
 * Verifica pre-pilota (8d, I3, AC10): limiti della firma e consegne ripetute a distanza di giorni.
 * Stripe ripete un evento fino a 3 giorni e permette di reinviarlo a mano dalla dashboard anche dopo:
 * ogni nuova consegna è firmata con l'ora dell'invio. Un evento già PROCESSED non produce effetti; un
 * evento diverso che arriva tardi per un pagamento già registrato non lo registra due volte.
 */

beforeEach(function () {
    Carbon::setTestNow('2027-06-01 10:00:00');
    $this->sim = stripeSimulator();
    $this->fx = bookableTenant('INSTANT');
    $this->reservation = startCheckout($this->fx);
    $this->sessionId = (string) latestPayment($this->fx, $this->reservation->id)->checkout_session_id;
});
afterEach(function () {
    resetStripeHttp();
    Carbon::setTestNow();
});

function replayEffects(array $fx): array
{
    return inTenant($fx['tenant'], fn () => [
        'succeeded' => PaymentEvent::query()->where('type', 'succeeded')->count(),
        'confirmed_emails' => OutboxMessage::query()->where('type', 'reservation.confirmed')->count(),
    ]);
}

it('firma: tolleranza di 5 minuti rispetto all\'ora reale, oltre → 400 senza registrare', function () {
    $this->sim->pay($this->sessionId);
    $object = $this->sim->lastSessionView($this->sessionId);

    // La verifica di stripe-php usa l'orologio reale (time()), non quello dei test.
    postStripeWebhook($this, $this->sim->event('checkout.session.completed', $object, $this->fx['account'], 'evt_old', signedAt: time() - 310))
        ->assertStatus(400)->assertJsonPath('error.code', 'INVALID_SIGNATURE');
    expect(WebhookEvent::query()->count())->toBe(0);

    postStripeWebhook($this, $this->sim->event('checkout.session.completed', $object, $this->fx['account'], 'evt_in_time', signedAt: time() - 280))
        ->assertOk()->assertJsonPath('status', 'RECEIVED');
    expect(reloadReservation($this->fx, $this->reservation->id)->status)->toBe(ReservationStatus::CONFIRMED);
});

it('firma con un segreto diverso o payload alterato dopo la firma → 400', function () {
    $signed = $this->sim->event('checkout.session.completed', $this->sim->lastSessionView($this->sessionId), $this->fx['account']);

    $tampered = $signed;
    $tampered['payload'] = str_replace('"livemode":false', '"livemode":true', $signed['payload']);
    postStripeWebhook($this, $tampered)->assertStatus(400);

    $timestamp = time();
    $wrongSecret = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$signed['payload'], 'whsec_altro');
    postStripeWebhook($this, $signed, $wrongSecret)->assertStatus(400);

    postStripeWebhook($this, ['payload' => 'non json', 'signature' => ''], 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.non json', StripeSimulator::WEBHOOK_SECRET))->assertStatus(400);

    expect(WebhookEvent::query()->count())->toBe(0);
});

it('lo stesso evento reinviato giorni dopo (firma nuova) → PROCESSED, nessun effetto nuovo', function () {
    $this->sim->pay($this->sessionId);
    $object = $this->sim->lastSessionView($this->sessionId);
    postStripeWebhook($this, $this->sim->event('checkout.session.completed', $object, $this->fx['account'], 'evt_replay'))->assertOk();
    $before = replayEffects($this->fx);
    $reads = count($this->sim->http->requestsTo('get', '/v1/checkout/sessions/.+'));

    Carbon::setTestNow('2027-06-06 10:00:00');
    postStripeWebhook($this, $this->sim->event('checkout.session.completed', $object, $this->fx['account'], 'evt_replay'))
        ->assertOk()->assertJsonPath('status', 'PROCESSED');

    expect(replayEffects($this->fx))->toBe($before)->toBe(['succeeded' => 1, 'confirmed_emails' => 1])
        ->and(WebhookEvent::query()->count())->toBe(1)
        ->and($this->sim->http->requestsTo('get', '/v1/checkout/sessions/.+'))->toHaveCount($reads);
});

it('un evento mai visto per un pagamento già registrato, arrivato giorni dopo → nessun doppio pagamento', function () {
    $intent = $this->sim->pay($this->sessionId);
    $object = $this->sim->lastSessionView($this->sessionId);
    postStripeWebhook($this, $this->sim->event('checkout.session.completed', $object, $this->fx['account'], 'evt_first'))->assertOk();

    Carbon::setTestNow('2027-06-04 09:00:00');
    postStripeWebhook($this, $this->sim->event('payment_intent.succeeded', $intent, $this->fx['account'], 'evt_late_pi'))->assertOk();
    postStripeWebhook($this, $this->sim->event('checkout.session.completed', $object, $this->fx['account'], 'evt_late_cs'))->assertOk();

    expect(replayEffects($this->fx))->toBe(['succeeded' => 1, 'confirmed_emails' => 1])
        ->and(reloadReservation($this->fx, $this->reservation->id)->status)->toBe(ReservationStatus::CONFIRMED)
        ->and(latestPayment($this->fx, $this->reservation->id)->status)->toBe(PaymentStatus::SUCCEEDED)
        ->and(WebhookEvent::query()->where('status', 'PROCESSED')->count())->toBe(3);
});

it('un evento vecchio di una sessione scaduta non riapre la prenotazione: si rilegge lo stato su Stripe', function () {
    // L'evento dice "complete" ma su Stripe la sessione non è mai stata pagata: arriva tardi e falsificato.
    $forged = $this->sim->lastSessionView($this->sessionId);
    $forged['status'] = 'complete';
    $forged['payment_status'] = 'paid';

    Carbon::setTestNow('2027-06-03 10:00:00');
    postStripeWebhook($this, $this->sim->event('checkout.session.completed', $forged, $this->fx['account'], 'evt_stale'))->assertOk();

    expect(reloadReservation($this->fx, $this->reservation->id)->status)->not->toBe(ReservationStatus::CONFIRMED)
        ->and(replayEffects($this->fx)['succeeded'])->toBe(0);
});
