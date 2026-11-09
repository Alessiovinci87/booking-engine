<?php

use App\Domain\Calendar\Enums\ExternalEventStatus;
use App\Domain\Calendar\Enums\SyncRunOutcome;
use App\Domain\Calendar\Http\RawResponse;
use App\Domain\Calendar\SafeHttpFetcher;

/*
 * Verifica pre-pilota (8g, 06 "Elaborazione" e test elencati alla riga 160): primo giro con calendario
 * vuoto, calendario molto grande, redirect verso IP interni scritti come letterali, evento senza UID
 * (chiave = hash delle date e del SUMMARY), stesso calendario rielaborato senza modifiche.
 */

it('primo giro di un calendario appena collegato e vuoto → SUCCESS, nessuna allerta anti-svuotamento', function () {
    $fx = calendarFixture();
    $fx['http']->responses[$fx['url']] = icsResponse(otaIcs('booking', []));

    $run = syncCalendar($fx);

    expect($run->outcome)->toBe(SyncRunOutcome::SUCCESS)
        ->and(calendarEvents($fx))->toBe([])
        ->and(freshCalendar($fx)->last_success_at)->not->toBeNull();
});

it('calendario con 1500 eventi sotto il limite di 2 MB: importati tutti; secondo giro identico senza modifiche', function () {
    $fx = calendarFixture();
    $events = [];
    for ($i = 0; $i < 1500; $i++) {
        $events[] = ['uid' => 'big'.$i.'@booking.com', 'in' => futureDay(1 + ($i % 700)), 'out' => futureDay(2 + ($i % 700))];
    }
    $ics = otaIcs('booking', $events);
    expect(strlen($ics))->toBeLessThan(SafeHttpFetcher::MAX_BYTES);
    $fx['http']->responses[$fx['url']] = icsResponse($ics);

    $started = microtime(true);
    expect(syncCalendar($fx)->outcome)->toBe(SyncRunOutcome::SUCCESS);
    $elapsed = microtime(true) - $started;

    $imported = calendarEvents($fx);
    expect($imported)->toHaveCount(1500)
        ->and(collect($imported)->every(fn ($e) => $e->status === ExternalEventStatus::ACTIVE))->toBeTrue()
        // Il giro deve stare ben dentro l'intervallo di polling (10 minuti). In locale su Windows 3000 eventi richiedono circa 230 s: annotato nel rapporto.
        ->and($elapsed)->toBeLessThan(300.0);

    fwrite(STDERR, sprintf('[1500 eventi: primo giro %.1f s]', $elapsed).PHP_EOL);

    // Secondo giro identico: stessi eventi, stesse date e stati (cambia solo last_seen_at).
    $snapshot = fn (): array => collect(calendarEvents($fx))->map(fn ($e) => [(string) $e->stay, $e->status->value, $e->id])->sortKeys()->all();
    $before = $snapshot();
    expect(syncCalendar($fx)->outcome)->toBe(SyncRunOutcome::SUCCESS)
        ->and($snapshot())->toBe($before);
});

it('redirect verso IP interni scritti come letterali → BLOCKED_ADDRESS, eventi intatti', function (string $location) {
    $fx = calendarFixture();
    $fx['http']->responses[$fx['url']] = icsResponse(otaIcs('booking', [['uid' => 'k1@booking.com', 'in' => futureDay(3), 'out' => futureDay(5)]]));
    syncCalendar($fx);

    $fx['http']->responses[$fx['url']] = new RawResponse(302, ['location' => $location], '');
    $run = syncCalendar($fx);

    expect($run->outcome)->toBe(SyncRunOutcome::ERROR)
        ->and($run->error_code)->toBe('BLOCKED_ADDRESS')
        ->and(calendarEvents($fx)['k1@booking.com']->status)->toBe(ExternalEventStatus::ACTIVE)
        ->and(collect($fx['http']->calls)->pluck('url')->all())->not->toContain($location);
})->with([
    'metadata cloud' => 'https://169.254.169.254/latest/meta-data/',
    'loopback' => 'https://127.0.0.1/export.ics',
    'rete privata' => 'https://10.0.0.1/export.ics',
    'IPv6 loopback' => 'https://[::1]/export.ics',
    'IPv4 mappato in IPv6' => 'https://[::ffff:127.0.0.1]/export.ics',
]);

it('redirect relativo o verso http → seguito solo se resta https e pubblico', function () {
    $fx = calendarFixture();
    $fx['http']->responses[$fx['url']] = new RawResponse(301, ['location' => 'http://ical.example.com/x.ics'], '');

    $run = syncCalendar($fx);

    expect($run->outcome)->toBe(SyncRunOutcome::ERROR)
        ->and($run->error_code)->not->toBeNull()
        ->and(calendarEvents($fx))->toBe([]);
});

it('evento senza UID: chiave stabile da date e SUMMARY, nessun duplicato al giro successivo', function () {
    $fx = calendarFixture();
    $ics = otaIcs('booking', [['uid' => null, 'in' => futureDay(4), 'out' => futureDay(6)]]);
    $fx['http']->responses[$fx['url']] = icsResponse($ics);

    syncCalendar($fx);
    syncCalendar($fx);

    expect(calendarEvents($fx))->toHaveCount(1);
});
