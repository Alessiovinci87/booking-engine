<?php

use App\Domain\Reservations\CancellationRefund;
use App\Domain\Reservations\Models\Reservation;
use Illuminate\Support\Carbon;

/*
 * Verifica pre-pilota (8i, I22) e ADR-0020 (issue #102): dopo l'anonimizzazione nessuna copia restituisce
 * i dati originali dell'ospite. La cache dell'Idempotency-Key salva il corpo delle risposte per 24 ore
 * (ADR-0011); le voci sono collegate all'ospite e l'anonimizzazione le cancella.
 */

beforeEach(function () {
    Carbon::setTestNow('2027-06-01 10:00:00');
    $this->fx = bookableTenant('INSTANT');
    $this->owner = panelUser($this->fx['tenant']);
    actingAsPanelUser($this, $this->owner['user'], passwordConfirmed: true);
});
afterEach(fn () => Carbon::setTestNow());

it('#102: dopo l\'anonimizzazione la risposta salvata della creazione non si ripete più con i dati originali', function () {
    $key = uuid7();
    $body = [
        'unit_id' => $this->fx['unit'], 'check_in' => '2027-07-10', 'check_out' => '2027-07-14', 'adults' => 2, 'children' => 0,
        'guest' => ['first_name' => 'Ottavia', 'last_name' => 'Brambilla', 'email' => 'ottavia.brambilla@example.test', 'phone' => '+39 333 7654321', 'country_code' => 'IT'],
        'locale' => 'it',
    ];
    $created = panelPost($this, '/api/v1/admin/reservations', $body, $key)->assertCreated();
    $id = $created->json('id');
    $guestId = inTenant($this->fx['tenant'], fn () => Reservation::query()->findOrFail($id)->guest_id);

    // Prima dell'anonimizzazione la stessa chiave ripete la risposta salvata, con i dati dell'ospite.
    $this->withHeaders(['Referer' => TEST_PANEL_ORIGIN.'/app', 'Idempotency-Key' => $key])->postJson('/api/v1/admin/reservations', $body)
        ->assertHeader('Idempotent-Replayed', 'true');

    inTenant($this->fx['tenant'], function () use ($id) {
        $reservation = Reservation::query()->findOrFail($id);
        machine()->cancel($reservation, CancellationRefund::for($reservation, null), null, null);
    });
    panelPost($this, "/api/v1/admin/guests/{$guestId}/erase")->assertOk();

    expect(panelGet($this, "/api/v1/admin/reservations/{$id}")->assertOk()->getContent())->not->toContain('Brambilla');

    // La voce della cache non c'è più: la richiesta con la stessa chiave non è un replay della risposta
    // salvata (è una richiesta nuova, che contiene solo ciò che il client ha appena reinviato).
    $again = $this->withHeaders(['Referer' => TEST_PANEL_ORIGIN.'/app', 'Idempotency-Key' => $key])->postJson('/api/v1/admin/reservations', $body);
    expect($again->headers->has('Idempotent-Replayed'))->toBeFalse()
        ->and($again->json('id'))->not->toBe($id);
});
