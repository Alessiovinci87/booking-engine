<?php

use App\Domain\Inventory\Enums\ConflictResolution;
use App\Domain\Inventory\Enums\ConflictStatus;
use App\Domain\Inventory\Models\InventoryConflict;
use App\Domain\Inventory\StateMachines\ConflictStateMachine;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Enums\RefundMethod;
use App\Domain\Payments\Enums\RefundStatus;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\StateMachines\PaymentStateMachine;
use App\Domain\Payments\StateMachines\RefundStateMachine;
use App\Domain\Quotes\Enums\QuoteStatus;
use App\Domain\Quotes\Models\Quote;
use App\Domain\Quotes\StateMachines\QuoteStateMachine;
use App\Domain\Reservations\CancellationRefund;
use App\Domain\Reservations\Enums\ReservationStatus;
use App\Domain\Reservations\Exceptions\IllegalTransition;
use Illuminate\Support\Facades\DB;

/*
 * Verifica pre-pilota (8f): ogni transizione non ammessa di Payment, Refund, Quote e InventoryConflict
 * viene rifiutata con IllegalTransition, senza cambiare lo stato né scrivere audit. La tabella degli
 * stati ammessi è scritta qui dalla specifica (03 sezioni 2–5, ADR-0011 punto 2, ADR-0012 punto 23),
 * non copiata dal codice: se il codice cambia una transizione senza ADR, il test fallisce.
 * Reservation è già esaustiva in Reservations/ReservationTransitionsTest.
 */

/**
 * Prova $op da ogni stato: negli stati $allowed deve riuscire, negli altri IllegalTransition con
 * stato e audit invariati. $reset porta la riga allo stato di partenza (scrittura SQL diretta, solo test).
 *
 * @param  list<BackedEnum>  $states
 * @param  list<BackedEnum>  $allowed
 * @return list<string> violazioni
 */
function guardViolations(string $tenant, string $table, string $id, array $states, array $allowed, Closure $reset, Closure $op, string $label): array
{
    $violations = [];

    foreach ($states as $from) {
        inTenant($tenant, fn () => $reset($from));
        $auditBefore = inTenant($tenant, fn () => DB::table('audit_log')->where('subject_id', $id)->count());

        try {
            inTenant($tenant, $op);
            if (! in_array($from, $allowed, true)) {
                $violations[] = "{$label} da {$from->value}: ammessa, la specifica non la prevede";
            }
        } catch (IllegalTransition) {
            if (in_array($from, $allowed, true)) {
                $violations[] = "{$label} da {$from->value}: rifiutata, la specifica la prevede";
            }
            $after = inTenant($tenant, fn () => DB::table($table)->where('id', $id)->value('status'));
            $auditAfter = inTenant($tenant, fn () => DB::table('audit_log')->where('subject_id', $id)->count());
            if ($after !== $from->value || $auditAfter !== $auditBefore) {
                $violations[] = "{$label} da {$from->value}: rifiutata ma stato o audit cambiati";
            }
        }
    }

    return $violations;
}

describe('Payment (03 sezione 2)', function () {
    beforeEach(function () {
        $this->fx = bookableTenant();
        $this->payment = latestPayment($this->fx, reservationIn($this->fx, ReservationStatus::AWAITING_PAYMENT)->id);
        $this->reset = fn (PaymentStatus $s) => DB::table('payments')->where('id', $this->payment->id)
            ->update(['status' => $s->value, 'captured_cents' => 10000, 'payment_intent_id' => 'pi_guard']);
        $this->machine = app(PaymentStateMachine::class);
        $this->fresh = fn (): Payment => Payment::query()->findOrFail($this->payment->id);
    });

    it('ogni metodo è ammesso solo dagli stati previsti', function () {
        $S = PaymentStatus::class;
        $cases = [
            // ADR-0011 punto 2: un Payment EXPIRED o FAILED può registrare un pagamento tardivo (T7).
            'markAuthorized' => [[PaymentStatus::PENDING, PaymentStatus::EXPIRED, PaymentStatus::FAILED], fn () => $this->machine->markAuthorized(($this->fresh)(), 'pi_guard', null)],
            'markSucceeded' => [[PaymentStatus::PENDING, PaymentStatus::CAPTURE_PENDING, PaymentStatus::EXPIRED, PaymentStatus::FAILED, PaymentStatus::PARTIALLY_REFUNDED, PaymentStatus::REFUNDED],
                fn () => $this->machine->markSucceeded(($this->fresh)(), 'pi_guard', 10000)],
            'markExpired' => [[PaymentStatus::PENDING], fn () => $this->machine->markExpired(($this->fresh)())],
            'markFailed' => [[PaymentStatus::PENDING], fn () => $this->machine->markFailed(($this->fresh)(), 'card_declined')],
            'requestCapture' => [[PaymentStatus::AUTHORIZED], fn () => $this->machine->requestCapture(($this->fresh)())],
            'markCaptureFailed' => [[PaymentStatus::CAPTURE_PENDING], fn () => $this->machine->markCaptureFailed(($this->fresh)(), 'expired')],
            'markAuthorizationCancelled' => [[PaymentStatus::AUTHORIZED], fn () => $this->machine->markAuthorizationCancelled(($this->fresh)())],
            // Rimborsi riusciti: parziale (anche successivi) e a saldo zero; ADR-0012 punto 23 dal REFUNDED.
            'applyRefund parziale' => [[PaymentStatus::SUCCEEDED, PaymentStatus::PARTIALLY_REFUNDED, PaymentStatus::REFUNDED], fn () => $this->machine->applyRefund(($this->fresh)(), 4000)],
            'applyRefund totale' => [[PaymentStatus::SUCCEEDED, PaymentStatus::PARTIALLY_REFUNDED], fn () => $this->machine->applyRefund(($this->fresh)(), 10000)],
        ];

        $violations = [];
        foreach ($cases as $label => [$allowed, $op]) {
            $violations = [...$violations, ...guardViolations($this->fx['tenant'], 'payments', $this->payment->id, $S::cases(), $allowed, $this->reset, $op, "Payment::{$label}")];
        }

        expect($violations)->toBe([]);
    });
});

describe('Refund (03 sezione 3)', function () {
    beforeEach(function () {
        $this->fx = bookableTenant();
        $reservation = reservationIn($this->fx, ReservationStatus::CONFIRMED);
        inTenant($this->fx['tenant'], fn () => machine()->cancel($reservation, CancellationRefund::for($reservation, null), null, null));
        $this->refund = inTenant($this->fx['tenant'], fn () => Refund::query()->sole());
        // Il pagamento torna SUCCEEDED a ogni prova: gli effetti sul Payment non devono mascherare quelli sul Refund.
        $this->reset = function (RefundStatus $s): void {
            DB::table('refunds')->where('id', $this->refund->id)
                ->update(['status' => $s->value, 'method' => RefundMethod::STRIPE->value, 'stripe_refund_id' => 're_guard', 'attempts' => 0]);
            DB::table('payments')->where('id', $this->refund->payment_id)->update(['status' => $s === RefundStatus::SUCCEEDED ? 'REFUNDED' : 'SUCCEEDED']);
        };
        $this->machine = app(RefundStateMachine::class);
        $this->fresh = fn (): Refund => Refund::query()->findOrFail($this->refund->id);
    });

    it('metodi del gestore e di Stripe ammessi solo dagli stati previsti', function () {
        $cases = [
            'markCancelled' => [[RefundStatus::PENDING], fn () => $this->machine->markCancelled(($this->fresh)())],
            'requeue (Riprova)' => [[RefundStatus::FAILED], fn () => $this->machine->requeue(($this->fresh)(), true)],
            'markOffline' => [[RefundStatus::FAILED], fn () => $this->machine->markOffline(($this->fresh)(), 'Bonifico del 3 marzo')],
            // ADR-0012 punto 23: solo da SUCCEEDED e solo per rimborsi Stripe.
            'markReversedByProvider' => [[RefundStatus::SUCCEEDED], fn () => $this->machine->markReversedByProvider(($this->fresh)())],
        ];

        $violations = [];
        foreach ($cases as $label => [$allowed, $op]) {
            $violations = [...$violations, ...guardViolations($this->fx['tenant'], 'refunds', $this->refund->id, RefundStatus::cases(), $allowed, $this->reset, $op, "Refund::{$label}")];
        }

        expect($violations)->toBe([]);
    });

    it('markReversedByProvider rifiuta un rimborso OFFLINE anche se SUCCEEDED', function () {
        inTenant($this->fx['tenant'], fn () => DB::table('refunds')->where('id', $this->refund->id)->update(['status' => 'SUCCEEDED', 'method' => 'OFFLINE']));

        expect(fn () => inTenant($this->fx['tenant'], fn () => $this->machine->markReversedByProvider(($this->fresh)())))->toThrow(IllegalTransition::class);
    });

    it('esiti del fornitore da PENDING: SUCCEEDED e FAILED ammessi', function () {
        $violations = [
            ...guardViolations($this->fx['tenant'], 'refunds', $this->refund->id, [RefundStatus::PENDING], [RefundStatus::PENDING], $this->reset,
                fn () => $this->machine->markSucceeded(($this->fresh)(), 're_guard'), 'Refund::markSucceeded'),
            ...guardViolations($this->fx['tenant'], 'refunds', $this->refund->id, [RefundStatus::PENDING], [RefundStatus::PENDING], $this->reset,
                fn () => $this->machine->markFailed(($this->fresh)()), 'Refund::markFailed'),
        ];

        expect($violations)->toBe([]);
    });

    it('atteso-fallito #101: markSucceeded e markFailed solo da PENDING (FAILED→SUCCEEDED solo offline, SUCCEEDED→FAILED solo da Stripe)', function () {
        $violations = [
            ...guardViolations($this->fx['tenant'], 'refunds', $this->refund->id, RefundStatus::cases(), [RefundStatus::PENDING], $this->reset,
                fn () => $this->machine->markSucceeded(($this->fresh)(), 're_guard'), 'Refund::markSucceeded'),
            ...guardViolations($this->fx['tenant'], 'refunds', $this->refund->id, RefundStatus::cases(), [RefundStatus::PENDING], $this->reset,
                fn () => $this->machine->markFailed(($this->fresh)()), 'Refund::markFailed'),
        ];

        expectedFailure('#101', fn () => expect($violations)->toBe([]));
    });
});

describe('Quote (03 sezione 4)', function () {
    beforeEach(function () {
        $this->fx = bookableTenant();
        $this->quote = quoteFor($this->fx, ['draft' => true]);
        $this->reset = fn (QuoteStatus $s) => DB::table('quotes')->where('id', $this->quote->id)
            ->update(['status' => $s->value, 'checkout_attempts' => 0, 'active_reservation_id' => null]);
        $this->machine = app(QuoteStateMachine::class);
        $this->fresh = fn (): Quote => Quote::query()->findOrFail($this->quote->id);
    });

    it('invio, scadenza e ritiro ammessi solo dagli stati previsti', function () {
        $cases = [
            // SENT → SENT è la copia del link ripetuta: nessun cambio di stato, ammessa.
            'send' => [[QuoteStatus::DRAFT, QuoteStatus::SENT], fn () => $this->machine->send(($this->fresh)(), 'link')],
            'expire' => [[QuoteStatus::DRAFT, QuoteStatus::SENT], fn () => $this->machine->expire(($this->fresh)())],
            'revoke' => [[QuoteStatus::DRAFT, QuoteStatus::SENT, QuoteStatus::IN_CHECKOUT], fn () => $this->machine->revoke(($this->fresh)(), null)],
        ];

        $violations = [];
        foreach ($cases as $label => [$allowed, $op]) {
            $violations = [...$violations, ...guardViolations($this->fx['tenant'], 'quotes', $this->quote->id, QuoteStatus::cases(), $allowed, $this->reset, $op, "Quote::{$label}")];
        }

        expect($violations)->toBe([]);
    });

    it('l\'accettazione (avvio del checkout) è ammessa solo da SENT e con tentativi disponibili', function () {
        $reservation = reservationIn($this->fx, ReservationStatus::AWAITING_PAYMENT, '[2027-09-10,2027-09-14)');

        $violations = guardViolations($this->fx['tenant'], 'quotes', $this->quote->id, QuoteStatus::cases(), [QuoteStatus::SENT], $this->reset,
            fn () => $this->machine->startCheckout(($this->fresh)(), $reservation), 'Quote::startCheckout');
        expect($violations)->toBe([]);

        // SENT ma tentativi esauriti: rifiutata.
        inTenant($this->fx['tenant'], fn () => DB::table('quotes')->where('id', $this->quote->id)
            ->update(['status' => 'SENT', 'active_reservation_id' => null, 'checkout_attempts' => DB::raw('max_checkout_attempts')]));
        expect(fn () => inTenant($this->fx['tenant'], fn () => $this->machine->startCheckout(($this->fresh)(), $reservation)))->toThrow(IllegalTransition::class);
    });
});

describe('InventoryConflict (03 sezione 5)', function () {
    beforeEach(function () {
        $this->fx = bookableTenant('REQUEST');
        $this->conflict = createConflictRow($this->fx['tenant'], $this->fx['unit'], '[2027-07-10,2027-07-14)');
        $this->reset = fn (ConflictStatus $s) => DB::table('inventory_conflicts')->where('id', $this->conflict)
            ->update(['status' => $s->value, 'resolution' => in_array($s, [ConflictStatus::RESOLVED], true) ? 'OTHER' : null,
                'resolution_notes' => in_array($s, [ConflictStatus::RESOLVED, ConflictStatus::IGNORED], true) ? 'nota' : null,
                'resolved_at' => in_array($s, [ConflictStatus::RESOLVED, ConflictStatus::IGNORED], true) ? now() : null]);
        $this->machine = app(ConflictStateMachine::class);
        $this->fresh = fn (): InventoryConflict => InventoryConflict::query()->findOrFail($this->conflict);
    });

    it('presa in carico, risoluzione e "ignora" ammesse solo dagli stati previsti', function () {
        $cases = [
            'investigate' => [[ConflictStatus::OPEN], fn () => $this->machine->investigate(($this->fresh)(), null)],
            'resolve' => [[ConflictStatus::OPEN, ConflictStatus::INVESTIGATING], fn () => $this->machine->resolve(($this->fresh)(), ConflictResolution::RELOCATED, 'Spostato', null)],
            'ignore' => [[ConflictStatus::OPEN, ConflictStatus::INVESTIGATING], fn () => $this->machine->ignore(($this->fresh)(), 'Falso allarme', null)],
        ];

        $violations = [];
        foreach ($cases as $label => [$allowed, $op]) {
            $violations = [...$violations, ...guardViolations($this->fx['tenant'], 'inventory_conflicts', $this->conflict, ConflictStatus::cases(), $allowed, $this->reset, $op, "Conflict::{$label}")];
        }

        expect($violations)->toBe([]);
    });

    it('la risoluzione automatica (evento esterno rimosso) vale solo da OPEN', function () {
        foreach (ConflictStatus::cases() as $from) {
            inTenant($this->fx['tenant'], fn () => ($this->reset)($from));
            $done = inTenant($this->fx['tenant'], fn () => $this->machine->resolveAutomatically(($this->fresh)()));
            $after = inTenant($this->fx['tenant'], fn () => DB::table('inventory_conflicts')->where('id', $this->conflict)->value('status'));

            expect($done)->toBe($from === ConflictStatus::OPEN, $from->value)
                ->and($after)->toBe($from === ConflictStatus::OPEN ? 'RESOLVED' : $from->value);
        }
    });
});
