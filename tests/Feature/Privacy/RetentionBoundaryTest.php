<?php

use App\Domain\Privacy\Enums\RetentionCategory;
use App\Domain\Privacy\RetentionService;
use App\Domain\Reservations\Enums\ReservationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * Verifica pre-pilota (8j, 09 "Conservazione", 7.2): limiti esatti delle durate (il giorno o il secondo
 * del limite è incluso, quello dopo no) e registro in AuditLog in modalità applicata: stessi conteggi
 * del rapporto, nessun valore personale, seconda esecuzione senza righe.
 */

function boundaryRetention(): RetentionService
{
    return app(RetentionService::class);
}

function boundaryValidate(RetentionCategory $category): void
{
    boundaryRetention()->validate($category, 'Avv. Prova', now()->toImmutable()->subDay());
}

function boundaryOutbox(string $tenant, string $sentAt): string
{
    $id = uuid7();
    inTenant($tenant, fn () => DB::table('outbox_messages')->insert([
        'id' => $id, 'tenant_id' => $tenant, 'type' => 'reservation.confirmed', 'dedupe_key' => 'limite:'.$id,
        'payload' => '{}', 'status' => 'SENT', 'sent_at' => $sentAt, 'available_at' => $sentAt, 'created_at' => $sentAt, 'updated_at' => $sentAt,
    ]));

    return $id;
}

function boundaryAudit(string $tenant, string $occurredAt): string
{
    $id = uuid7();
    inTenant($tenant, fn () => DB::table('audit_log')->insert([
        'id' => $id, 'tenant_id' => $tenant, 'actor_type' => 'SYSTEM', 'action' => 'prova.limite',
        'subject_type' => 'tenant', 'changes' => '{}', 'occurred_at' => $occurredAt,
    ]));

    return $id;
}

it('B: ospite con check-out esattamente 24 mesi di calendario fa incluso (730 giorni non bastano), un giorno dopo escluso; audit applicato coerente e senza dati personali', function () {
    $fx = bookableTenant();
    $onLimit = reservationIn($fx, ReservationStatus::CONFIRMED, '[2027-07-10,2027-07-14)');
    $dayAfter = reservationIn($fx, ReservationStatus::CONFIRMED, '[2027-07-20,2027-07-23)');
    inTenant($fx['tenant'], fn () => DB::table('guests')->where('id', $dayAfter->guest_id)->update(['last_name' => 'Fuorilimite']));
    expect($onLimit->guest_id)->not->toBe($dayAfter->guest_id);
    // Secondo ospite: check-out il giorno dopo il limite.
    inTenant($fx['tenant'], fn () => DB::table('reservations')->where('id', $dayAfter->id)->update(['stay' => '[2027-07-12,2027-07-15)']));

    // 24 mesi di calendario, non 730 giorni: con il 29 febbraio 2028 di mezzo, 730 giorni dopo il limite non è ancora raggiunto.
    $this->travelTo(CarbonImmutable::parse('2027-07-14 03:00:00')->addDays(730));
    expect(now()->toDateString())->toBe('2029-07-13')
        ->and(boundaryRetention()->runTenant($fx['tenant'], now()->toImmutable())['B_GUEST_IDENTITY'])->toBe(['mode' => 'simulation', 'months' => 24, 'rows' => 0]);

    $this->travelTo(CarbonImmutable::parse('2027-07-14 03:00:00')->addMonthsNoOverflow(24));
    expect(boundaryRetention()->runTenant($fx['tenant'], now()->toImmutable())['B_GUEST_IDENTITY'])->toBe(['mode' => 'simulation', 'months' => 24, 'rows' => 1]);

    boundaryValidate(RetentionCategory::B_GUEST_IDENTITY);
    $report = boundaryRetention()->runTenant($fx['tenant'], now()->toImmutable());

    $anonymized = fn (string $guest) => inTenant($fx['tenant'], fn () => DB::table('guests')->where('id', $guest)->value('anonymized_at'));
    expect($report['B_GUEST_IDENTITY'])->toBe(['mode' => 'applied', 'months' => 24, 'rows' => 1])
        ->and($anonymized($onLimit->guest_id))->not->toBeNull()
        ->and($anonymized($dayAfter->guest_id))->toBeNull();

    $audit = inTenant($fx['tenant'], fn () => DB::table('audit_log')->where('action', 'retention.run')->orderByDesc('occurred_at')->orderByDesc('id')->first());
    expect(json_decode($audit->changes, true))->toEqual($report)
        ->and($audit->changes)->not->toContain('Fuorilimite')->not->toContain('example.test');

    // Seconda esecuzione: niente da fare.
    expect(boundaryRetention()->runTenant($fx['tenant'], now()->toImmutable())['B_GUEST_IDENTITY']['rows'])->toBe(0);
});

it('G e F (30 giorni, 24 mesi): messaggio inviato e riga di audit esattamente al limite inclusi, un secondo dopo esclusi', function () {
    $fx = bookableTenant();
    $this->travelTo('2028-03-01 03:00:00');
    $now = now()->toImmutable();
    $g30 = $now->subDays(30);
    $f730 = $now->subMonthsNoOverflow(24); // 24 mesi di calendario
    $gOn = boundaryOutbox($fx['tenant'], $g30->toDateTimeString());
    $gAfter = boundaryOutbox($fx['tenant'], $g30->addSecond()->toDateTimeString());
    $fOn = boundaryAudit($fx['tenant'], $f730->toDateTimeString());
    $fAfter = boundaryAudit($fx['tenant'], $f730->addSecond()->toDateTimeString());
    boundaryValidate(RetentionCategory::G_COMMUNICATIONS);
    boundaryValidate(RetentionCategory::F_SECURITY_AUDIT);

    $report = boundaryRetention()->runTenant($fx['tenant'], $now);

    $exists = fn (string $table, string $id) => inTenant($fx['tenant'], fn () => DB::table($table)->where('id', $id)->exists());
    expect($exists('outbox_messages', $gOn))->toBeFalse()
        ->and($exists('outbox_messages', $gAfter))->toBeTrue()
        ->and($exists('audit_log', $fOn))->toBeFalse()
        ->and($exists('audit_log', $fAfter))->toBeTrue()
        ->and($report['G_COMMUNICATIONS']['mode'])->toBe('applied')
        ->and($report['F_SECURITY_AUDIT'])->toBe(['mode' => 'applied', 'months' => 24, 'rows' => 1]);
});

it('E: evento importato con check-out esattamente 30 giorni fa incluso, un giorno dopo escluso', function () {
    $tenant = createTenantRow();
    $unit = goldenUnitRows($tenant)['unit'];
    $this->travelTo('2028-03-01 03:00:00');
    $limit = now()->toImmutable()->subDays(30)->toDateString();
    $dayAfter = now()->toImmutable()->subDays(29)->toDateString();
    $on = createExternalEventRow($tenant, $unit, '['.now()->subDays(33)->toDateString().','.$limit.')');
    $after = createExternalEventRow($tenant, $unit, '['.now()->subDays(32)->toDateString().','.$dayAfter.')');
    boundaryValidate(RetentionCategory::E_IMPORTED_EVENTS);

    $report = boundaryRetention()->runTenant($tenant, now()->toImmutable());

    $events = inTenant($tenant, fn () => DB::table('external_calendar_events')->pluck('id')->all());
    expect($report['E_IMPORTED_EVENTS'])->toBe(['mode' => 'applied', 'days' => 30, 'rows' => 1])
        ->and($events)->toContain($after)->not->toContain($on);
});
