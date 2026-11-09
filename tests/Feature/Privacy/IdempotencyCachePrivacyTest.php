<?php

use App\Domain\Reservations\CancellationRefund;
use App\Domain\Reservations\Models\Reservation;
use Illuminate\Support\Carbon;

/*
 * Verifica pre-pilota (8i, I22): dopo l'anonimizzazione nessuna copia restituisce i dati originali
 * dell'ospite. La cache dell'Idempotency-Key salva il corpo delle risposte per 24 ore (ADR-0011): un
 * replay della creazione manuale li restituisce ancora. Decisione aperta nella issue #102.
 */

beforeEach(function () {
    Carbon::setTestNow('2027-06-01 10:00:00');
    $this->fx = bookableTenant('INSTANT');
    $this->owner = panelUser($this->fx['tenant']);
    actingAsPanelUser($this, $this->owner['user'], passwordConfirmed: true);
});
afterEach(fn () => Carbon::setTestNow());

it('#102: il replay di una POST dopo l\'anonimizzazione non restituisce i dati originali dell\'ospite', function () {
    $key = uuid7();
    $body = [
        'unit_id' => $this->fx['unit'], 'check_in' => '2027-07-10', 'check_out' => '2027-07-14', 'adults' => 2, 'children' => 0,
        'guest' => ['first_name' => 'Ottavia', 'last_name' => 'Brambilla', 'email' => 'ottavia.brambilla@example.test', 'phone' => '+39 333 7654321', 'country_code' => 'IT'],
        'locale' => 'it',
    ];
    $created = panelPost($this, '/api/v1/admin/reservations', $body, $key)->assertCreated();
    $id = $created->json('id');
    $guestId = inTenant($this->fx['tenant'], fn () => Reservation::query()->findOrFail($id)->guest_id);

    inTenant($this->fx['tenant'], function () use ($id) {
        $reservation = Reservation::query()->findOrFail($id);
        machine()->cancel($reservation, CancellationRefund::for($reservation, null), null, null);
    });
    panelPost($this, "/api/v1/admin/guests/{$guestId}/erase")->assertOk();

    // La risorsa riletta è anonimizzata: il controllo che conta è sul replay.
    expect(panelGet($this, "/api/v1/admin/reservations/{$id}")->assertOk()->getContent())->not->toContain('Brambilla');

    $replay = $this->withHeaders(['Referer' => TEST_PANEL_ORIGIN.'/app', 'Idempotency-Key' => $key])->postJson('/api/v1/admin/reservations', $body);

    expectedFailure('#102', fn () => expect($replay->getContent())->not->toContain('Brambilla')->not->toContain('ottavia.brambilla'));
});
