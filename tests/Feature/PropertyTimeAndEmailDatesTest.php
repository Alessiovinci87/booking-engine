<?php

use App\Domain\Communications\EmailDates;
use App\Domain\Inventory\PropertyClock;
use App\Domain\Quotes\Models\Quote;
use App\Domain\Quotes\Outbox\SendQuoteEmail;
use App\Domain\Reservations\Enums\ReservationStatus;
use App\Domain\Reservations\Models\Reservation;
use App\Domain\Reservations\Outbox\ReservationEmail;
use App\Domain\Reservations\Outbox\SendReservationEmail;
use App\Domain\Tenancy\Models\OutboxMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/*
 * Verifica pre-pilota, osservazioni minori (decisione 5):
 * - date leggibili nelle email: italiano "10/07/2027", inglese "10 July 2027";
 * - scadenza del preventivo e "oggi" lato server nel fuso della struttura (Europe/Rome), non UTC.
 * ("24 mesi" in mesi di calendario: Privacy/RetentionBoundaryTest e Privacy/RetentionServiceTest.)
 * Ora di riferimento: 22:30 UTC, cioè già il giorno dopo a Roma (00:30, ora legale).
 */

afterEach(fn () => Carbon::setTestNow());

it('EmailDates: italiano gg/mm/aaaa, inglese "10 July 2027"; gli istanti nel fuso indicato', function () {
    $day = CarbonImmutable::parse('2027-07-10');

    expect(EmailDates::date($day, 'it'))->toBe('10/07/2027')
        ->and(EmailDates::date($day, 'en'))->toBe('10 July 2027')
        ->and(EmailDates::dateTime(CarbonImmutable::parse('2027-06-03 22:30:00', 'UTC'), 'it', 'Europe/Rome'))->toBe('04/06/2027 00:30')
        ->and(EmailDates::dateTime(CarbonImmutable::parse('2027-06-03 22:30:00', 'UTC'), 'en', 'Europe/Rome'))->toBe('4 June 2027, 00:30');
});

it('PropertyClock: "oggi" a Roma è già domani alle 22:30 UTC; una data senza ora scade a fine giornata locale', function () {
    $now = CarbonImmutable::parse('2027-06-01 22:30:00', 'UTC');

    expect(PropertyClock::today('Europe/Rome', $now)->toDateString())->toBe('2027-06-02')
        ->and(PropertyClock::today('UTC', $now)->toDateString())->toBe('2027-06-01')
        ->and(PropertyClock::localInstant('2027-06-05T18:00', 'Europe/Rome')->toIso8601ZuluString())->toBe('2027-06-05T16:00:00Z')
        ->and(PropertyClock::localInstant('2027-06-05T18:00:00Z', 'Europe/Rome')->toIso8601ZuluString())->toBe('2027-06-05T18:00:00Z')
        ->and(PropertyClock::localInstant('2027-06-05', 'Europe/Rome')->toIso8601ZuluString())->toBe('2027-06-05T21:59:59Z');
});

it('email del preventivo (EN): date leggibili e scadenza nell\'ora della struttura, non in UTC', function () {
    Carbon::setTestNow('2027-06-01 22:30:00');
    $fx = bookableTenant();
    $quote = quoteFor($fx, ['draft' => true]); // ospite EN, scadenza predefinita 48 h: 2027-06-03 22:30 UTC
    signedInOwner($this, $fx['tenant']);
    panelPost($this, "/api/v1/admin/quotes/{$quote->id}/send", ['channel' => 'email'])->assertOk();
    $message = inTenant($fx['tenant'], fn () => OutboxMessage::query()->where('type', 'quote.sent')->firstOrFail());

    Mail::fake();
    inTenant($fx['tenant'], fn () => app(SendQuoteEmail::class)->handle($message));
    $text = Mail::sent(ReservationEmail::class)->first()->render();

    expect($text)->toContain('from 10 July 2027 to 14 July 2027')
        ->and($text)->toContain('valid until 4 June 2027, 00:30 (property time, Europe/Rome)')
        ->and($text)->not->toContain('2027-07-10')
        ->and($text)->not->toContain('UTC');
});

it('email della prenotazione (IT): date gg/mm/aaaa', function () {
    Carbon::setTestNow('2027-06-01 10:00:00');
    $fx = bookableTenant('INSTANT');
    $reservation = reservationIn($fx, ReservationStatus::CONFIRMED);
    inTenant($fx['tenant'], fn () => DB::table('reservations')->where('id', $reservation->id)->update(['guest_locale' => 'it']));
    $message = inTenant($fx['tenant'], fn () => OutboxMessage::query()->where('type', 'reservation.confirmed')->firstOrFail());

    Mail::fake();
    inTenant($fx['tenant'], fn () => app(SendReservationEmail::class)->handle($message));
    $mail = Mail::sent(ReservationEmail::class)->first();
    $text = $mail->subjectLine."\n".$mail->render();

    expect($text)->toContain('10/07/2027')->and($text)->toContain('14/07/2027')->and($text)->not->toContain('2027-07-10');
});

it('preventivo dal pannello: check-in "oggi" e scadenza senza fuso valgono nel fuso della struttura', function () {
    Carbon::setTestNow('2027-06-01 22:30:00'); // a Roma è già il 2 giugno
    $fx = bookableTenant();
    signedInOwner($this, $fx['tenant']);
    $body = fn (array $extra) => ['unit_id' => $fx['unit'], 'adults' => 2, 'guest_name' => 'Ada', 'guest_email' => 'ada@example.test', ...$extra];

    // Il 1° giugno è già passato a Roma, anche se in UTC è ancora oggi.
    panelPost($this, '/api/v1/admin/quotes', $body(['check_in' => '2027-06-01', 'check_out' => '2027-06-05']))
        ->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['check_in']]]]);

    // Il 2 giugno è "oggi" a Roma: ammesso. Scadenza "18:00" senza fuso = 18:00 a Roma = 16:00 UTC.
    $id = panelPost($this, '/api/v1/admin/quotes', $body(['check_in' => '2027-06-02', 'check_out' => '2027-06-06', 'expires_at' => '2027-06-05T18:00']))
        ->assertCreated()->assertJsonPath('data.expires_at', '2027-06-05T16:00:00Z')->json('data.id');
    expect(inTenant($fx['tenant'], fn () => Quote::query()->findOrFail($id)->expires_at->toIso8601ZuluString()))->toBe('2027-06-05T16:00:00Z');

    // Scadenza già passata nell'ora della struttura (00:15 a Roma = 22:15 UTC di ieri).
    panelPost($this, '/api/v1/admin/quotes', $body(['check_in' => '2027-06-10', 'check_out' => '2027-06-12', 'expires_at' => '2027-06-02T00:15']))
        ->assertStatus(400)->assertJsonStructure(['error' => ['details' => ['fields' => ['expires_at']]]]);
});

it('anonimizzazione: una prenotazione con check-out "oggi" a Roma non è più attiva, anche se in UTC è ancora ieri', function () {
    Carbon::setTestNow('2027-06-01 10:00:00');
    $fx = bookableTenant('INSTANT');
    $reservation = reservationIn($fx, ReservationStatus::CONFIRMED, '[2027-06-05,2027-06-08)');
    inTenant($fx['tenant'], fn () => DB::table('reservations')->where('id', $reservation->id)->update(['stay' => '[2027-05-30,2027-06-02)']));
    $owner = panelUser($fx['tenant']);

    // 1° giugno 21:30 UTC = 23:30 a Roma: il check-out è domani, la prenotazione è ancora attiva.
    Carbon::setTestNow('2027-06-01 21:30:00');
    actingAsPanelUser($this, $owner['user'], passwordConfirmed: true);
    panelPost($this, "/api/v1/admin/guests/{$reservation->guest_id}/erase")
        ->assertStatus(409)->assertJsonPath('error.code', 'GUEST_HAS_ACTIVE_RESERVATION');

    // 22:30 UTC = 00:30 del 2 giugno a Roma: il check-out è oggi, il soggiorno è concluso.
    Carbon::setTestNow('2027-06-01 22:30:00');
    actingAsPanelUser($this, $owner['user'], passwordConfirmed: true);
    panelPost($this, "/api/v1/admin/guests/{$reservation->guest_id}/erase")->assertOk();
    expect(inTenant($fx['tenant'], fn () => Reservation::query()->findOrFail($reservation->id)->status))->toBe(ReservationStatus::CONFIRMED);
});
