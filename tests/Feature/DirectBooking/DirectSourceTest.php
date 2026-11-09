<?php

use App\Domain\Payments\Gateway\Fake\FakeCustomerAction;
use App\Domain\Reservations\Enums\ReservationChannel;
use App\Domain\Reservations\Enums\ReservationStatus;
use App\Domain\Reservations\LegalAcceptance;
use App\Domain\Reservations\Models\Reservation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * 10.1 (ADR-0022): il link della struttura porta la provenienza `?da=`, che la pagina ospite invia come
 * `source` con la prenotazione. Si salva solo sulla prenotazione (`reservations.direct_source`), compare
 * nel dettaglio del pannello e nelle metriche, e il pannello riceve i link pronti per lingua e provenienza.
 */

beforeEach(function () {
    Carbon::setTestNow('2027-06-01 10:00:00');
    $this->fx = bookableTenant('INSTANT');
    $this->url = "/api/v1/public/{$this->fx['slug']}/{$this->fx['property_slug']}/reservations";
});
afterEach(fn () => Carbon::setTestNow());

function directBody(array $fx, array $overrides = [], string $checkIn = '2027-07-10', string $checkOut = '2027-07-14'): array
{
    return array_replace([
        'unit_id' => $fx['unit'], 'check_in' => $checkIn, 'check_out' => $checkOut, 'adults' => 2, 'children' => 0,
        'guest' => ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => 'ada@example.test', 'phone' => '+44 20 7946 0000', 'country_code' => 'GB', 'notes' => null],
        'locale' => 'it',
        'accepted_terms_version' => LegalAcceptance::version('https://example.test/termini'),
        'accepted_privacy_version' => LegalAcceptance::version('https://example.test/privacy'),
        'expected_total_cents' => 54000,
    ], $overrides);
}

function directReservation(array $fx, string $code): Reservation
{
    return inTenant($fx['tenant'], fn () => Reservation::query()->where('code', $code)->firstOrFail());
}

it('salva la provenienza sulla prenotazione dalla pagina ospite; senza provenienza resta vuota', function () {
    $withSource = $this->withHeaders(['Idempotency-Key' => uuid7()])->postJson($this->url, directBody($this->fx, ['source' => 'instagram']))->assertCreated();
    $without = $this->withHeaders(['Idempotency-Key' => uuid7()])->postJson($this->url, directBody($this->fx, [], '2027-07-20', '2027-07-24'))->assertCreated();

    expect(directReservation($this->fx, $withSource->json('reservation_code'))->direct_source?->value)->toBe('instagram')
        ->and(directReservation($this->fx, $without->json('reservation_code'))->direct_source)->toBeNull()
        ->and($withSource->headers->getCookies())->toBe([]);
});

it('rifiuta una provenienza fuori elenco con 400 e non crea la prenotazione', function () {
    $this->withHeaders(['Idempotency-Key' => uuid7()])->postJson($this->url, directBody($this->fx, ['source' => 'tiktok']))
        ->assertStatus(400)
        ->assertJsonPath('error.code', 'VALIDATION_FAILED');

    expect(inTenant($this->fx['tenant'], fn () => Reservation::query()->count()))->toBe(0);
});

it('il database ammette la provenienza solo sulle prenotazioni DIRECT_WEB e solo con i valori previsti', function () {
    $r = reservationIn($this->fx, ReservationStatus::CONFIRMED);

    expect(fn () => inTenant($this->fx['tenant'], fn () => DB::transaction(fn () => DB::statement(
        "UPDATE reservations SET direct_source = 'tiktok' WHERE id = ?", [$r->id],
    ))))->toThrow(QueryException::class);

    $manual = inTenant($this->fx['tenant'], fn () => machine()->createManual(newReservationData($this->fx, '[2027-09-10,2027-09-14)', channel: ReservationChannel::MANUAL))->reservation);

    expect(fn () => inTenant($this->fx['tenant'], fn () => DB::transaction(fn () => DB::statement(
        "UPDATE reservations SET direct_source = 'sito' WHERE id = ?", [$manual->id],
    ))))->toThrow(QueryException::class);
});

it('il dettaglio della prenotazione nel pannello mostra la provenienza', function () {
    $code = $this->withHeaders(['Idempotency-Key' => uuid7()])->postJson($this->url, directBody($this->fx, ['source' => 'qr']))->json('reservation_code');
    $r = directReservation($this->fx, $code);
    signedInOwner($this, $this->fx['tenant']);

    panelGet($this, "/api/v1/admin/reservations/{$r->id}")->assertOk()->assertJsonPath('direct_source', 'qr');
});

it('le metriche contano le prenotazioni dirette confermate per provenienza', function () {
    foreach ([['instagram', '2027-07-01', '2027-07-05'], ['instagram', '2027-07-10', '2027-07-14'], [null, '2027-07-20', '2027-07-24']] as [$source, $in, $out]) {
        $code = $this->withHeaders(['Idempotency-Key' => uuid7()])->postJson($this->url, directBody($this->fx, $source === null ? [] : ['source' => $source], $in, $out))->assertCreated()->json('reservation_code');
        simulateCustomer($this->fx, directReservation($this->fx, $code), FakeCustomerAction::PAY);
    }
    // Una prenotazione con provenienza ma non confermata non conta.
    $this->withHeaders(['Idempotency-Key' => uuid7()])->postJson($this->url, directBody($this->fx, ['source' => 'google'], '2027-07-25', '2027-07-29'))->assertCreated();

    signedInOwner($this, $this->fx['tenant']);
    $bySource = collect(panelGet($this, '/api/v1/admin/metrics?from=2027-07-01&to=2027-07-31')->assertOk()->json('data.by_source'))->keyBy(fn ($row) => $row['source'] ?? 'none');

    expect($bySource['instagram'])->toBe(['source' => 'instagram', 'reservations' => 2, 'direct_revenue_cents' => 108000])
        ->and($bySource['none'])->toBe(['source' => null, 'reservations' => 1, 'direct_revenue_cents' => 54000])
        ->and($bySource['google']['reservations'])->toBe(0)
        ->and($bySource->keys()->sort()->values()->all())->toBe(['email', 'facebook', 'google', 'instagram', 'none', 'qr', 'sito', 'whatsapp']);
});

it('il pannello riceve i link della struttura per lingua e provenienza, senza dati degli ospiti', function () {
    signedInOwner($this, $this->fx['tenant']);
    $base = rtrim((string) config('app.url'), '/')."/p/{$this->fx['slug']}/{$this->fx['property_slug']}";

    $data = panelGet($this, "/api/v1/admin/properties/{$this->fx['property']}/direct-booking")->assertOk()->json('data');

    expect($data['published'])->toBeTrue()
        ->and($data['links']['it']['plain'])->toBe("{$base}?lang=it")
        ->and($data['links']['en']['instagram'])->toBe("{$base}?lang=en&da=instagram")
        ->and($data['links']['it']['qr'])->toBe("{$base}?lang=it&da=qr")
        ->and($data['embed']['it'])->toBe(rtrim((string) config('app.url'), '/')."/e/{$this->fx['slug']}/{$this->fx['property_slug']}?lang=it&da=sito")
        ->and($data['embed']['script'])->toBe(rtrim((string) config('app.url'), '/').'/embed.js')
        ->and(json_encode($data))->not->toContain('@');
});

it('struttura di un altro tenant: 404', function () {
    $other = bookableTenant('INSTANT');
    signedInOwner($this, $this->fx['tenant']);

    panelGet($this, "/api/v1/admin/properties/{$other['property']}/direct-booking")->assertNotFound();
});
