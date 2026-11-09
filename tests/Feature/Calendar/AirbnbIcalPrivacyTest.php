<?php

use App\Domain\Calendar\Enums\ExternalEventStatus;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
 * Verifica pre-pilota (decisione 6), 06 "Import" e 09: con un file realistico di Airbnb (inventato) si
 * salvano solo date, UID e sommario ridotto. DESCRIPTION (URL della prenotazione, ultime cifre del
 * telefono), ATTENDEE, ORGANIZER, LOCATION, COMMENT e un SUMMARY con un nome non finiscono in database,
 * nei log o nelle risposte del pannello.
 */

/** Valori dell'ospite presenti solo nei campi da scartare. */
const AIRBNB_GUEST_VALUES = [
    'HMXQ7K2P9R', 'HMZT4W8N3B', 'airbnb.com/hosting/reservations', '7493', '2618',
    'Gianmarco', 'Spadafora', 'gianmarco.spadafora', 'Via dei Coronari', 'Arrivo verso le 22',
];

function airbnbRealisticIcs(): string
{
    $in1 = str_replace('-', '', futureDay(12));
    $out1 = str_replace('-', '', futureDay(16));
    $in2 = str_replace('-', '', futureDay(30));
    $out2 = str_replace('-', '', futureDay(33));
    $in3 = str_replace('-', '', futureDay(40));
    $out3 = str_replace('-', '', futureDay(41));
    $in4 = str_replace('-', '', futureDay(50));
    $out4 = str_replace('-', '', futureDay(52));

    // Struttura di un export di Airbnb: DTEND esclusivo, DESCRIPTION su più righe con "\n" e righe
    // ripiegate (RFC 5545, spazio iniziale), blocchi "Not available" senza DESCRIPTION.
    $lines = [
        'BEGIN:VCALENDAR',
        'PRODID;X-RICAL-TZSOURCE=TZINFO:-//Airbnb Inc//Hosting Calendar 1.0//EN',
        'CALSCALE:GREGORIAN',
        'VERSION:2.0',
        'BEGIN:VEVENT',
        'DTEND;VALUE=DATE:'.$out1,
        'DTSTART;VALUE=DATE:'.$in1,
        'UID:1418fb94e984-7c8b2b4f9d0a1e3c5f7a9b1d3e5f7a9b@airbnb.com',
        'DESCRIPTION:Reservation URL: https://www.airbnb.com/hosting/reservations/',
        ' details/HMXQ7K2P9R\nPhone Number (Last 4 Digits): 7493',
        'SUMMARY:Reserved',
        'END:VEVENT',
        'BEGIN:VEVENT',
        'DTEND;VALUE=DATE:'.$out2,
        'DTSTART;VALUE=DATE:'.$in2,
        'UID:1418fb94e984-0a2c4e6f8b0d2f4a6c8e0b2d4f6a8c0e@airbnb.com',
        'DESCRIPTION:Reservation URL: https://www.airbnb.com/hosting/reservations/details/HMZT4W8N3B\nPhone Number (Last 4 Digits): 2618',
        'SUMMARY:Reserved',
        'ATTENDEE;CN=Gianmarco Spadafora:mailto:gianmarco.spadafora@example.test',
        'ORGANIZER;CN=Gianmarco Spadafora:mailto:gianmarco.spadafora@example.test',
        'LOCATION:Via dei Coronari 12\, Roma',
        'COMMENT:Arrivo verso le 22',
        'END:VEVENT',
        'BEGIN:VEVENT',
        'DTEND;VALUE=DATE:'.$out3,
        'DTSTART;VALUE=DATE:'.$in3,
        'UID:7f3e2d1c0b9a-airbnb-blocked-0001@airbnb.com',
        'SUMMARY:Airbnb (Not available)',
        'END:VEVENT',
        // SUMMARY con un nome (calendario personalizzato): il testo non è un'etichetta neutra, si scarta.
        'BEGIN:VEVENT',
        'DTEND;VALUE=DATE:'.$out4,
        'DTSTART;VALUE=DATE:'.$in4,
        'UID:7f3e2d1c0b9a-airbnb-named-0002@airbnb.com',
        'SUMMARY:Gianmarco Spadafora (2 ospiti)',
        'END:VEVENT',
        // Evento non valido (data illeggibile) con DESCRIPTION: si salta e si conta nei log.
        'BEGIN:VEVENT',
        'DTEND;VALUE=DATE:'.$out1,
        'DTSTART;VALUE=DATE:2027XX10',
        'UID:7f3e2d1c0b9a-airbnb-invalid-0003@airbnb.com',
        'DESCRIPTION:Reservation URL: https://www.airbnb.com/hosting/reservations/details/HMXQ7K2P9R',
        'SUMMARY:Reserved',
        'END:VEVENT',
        'END:VCALENDAR',
    ];

    return implode("\r\n", $lines)."\r\n";
}

it('Airbnb realistico: si salvano solo date, UID e sommario ridotto; nulla dell\'ospite in database, log o pannello', function () {
    $fx = calendarFixture('AIRBNB');
    $fx['http']->responses[$fx['url']] = icsResponse(airbnbRealisticIcs());
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $m) use (&$logs): void {
        $logs[] = $m->level.' '.$m->message.' '.json_encode($m->context);
    });

    syncCalendar($fx);

    // 1. Solo date, UID e sommario ridotto.
    $events = calendarEvents($fx);
    expect(array_keys($events))->toEqualCanonicalizing([
        '1418fb94e984-7c8b2b4f9d0a1e3c5f7a9b1d3e5f7a9b@airbnb.com',
        '1418fb94e984-0a2c4e6f8b0d2f4a6c8e0b2d4f6a8c0e@airbnb.com',
        '7f3e2d1c0b9a-airbnb-blocked-0001@airbnb.com',
        '7f3e2d1c0b9a-airbnb-named-0002@airbnb.com',
    ]);
    $first = $events['1418fb94e984-7c8b2b4f9d0a1e3c5f7a9b1d3e5f7a9b@airbnb.com'];
    expect((string) $first->stay)->toBe('['.futureDay(12).','.futureDay(16).')')
        ->and($first->status)->toBe(ExternalEventStatus::ACTIVE)
        ->and($first->summary_redacted)->toBe('Reserved')
        ->and($events['7f3e2d1c0b9a-airbnb-blocked-0001@airbnb.com']->summary_redacted)->toBe('Airbnb (Not available)')
        ->and($events['7f3e2d1c0b9a-airbnb-named-0002@airbnb.com']->summary_redacted)->toBeNull();

    // Colonne della tabella: nessuna destinata a DESCRIPTION o altri campi dell'ospite.
    $columns = inTenant($fx['tenant'], fn () => array_map(fn (object $c) => $c->column_name, DB::select(
        "SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'external_calendar_events'"
    )));
    expect($columns)->not->toContain('description')->not->toContain('attendee')->not->toContain('location')->not->toContain('raw');

    // 2. Database: nessuna colonna di testo o JSON di nessuna tabella leggibile contiene i valori.
    $found = inTenant($fx['tenant'], function (): array {
        $columns = DB::select(<<<'SQL'
            SELECT cls.relname AS table_name, att.attname AS column_name
            FROM pg_class cls
            JOIN pg_namespace ns ON ns.oid = cls.relnamespace AND ns.nspname = 'public'
            JOIN pg_attribute att ON att.attrelid = cls.oid AND att.attnum > 0 AND NOT att.attisdropped
            WHERE cls.relkind IN ('r', 'p')
              AND att.atttypid IN ('text'::regtype, 'varchar'::regtype, 'json'::regtype, 'jsonb'::regtype)
              AND has_column_privilege(cls.oid, att.attnum, 'SELECT')
            SQL);
        $found = [];

        foreach ($columns as $column) {
            foreach (AIRBNB_GUEST_VALUES as $value) {
                $hit = DB::selectOne(sprintf('SELECT 1 AS hit FROM public."%s" WHERE "%s"::text ILIKE ? LIMIT 1', $column->table_name, $column->column_name), ['%'.$value.'%']);

                if ($hit !== null) {
                    $found[] = "{$column->table_name}.{$column->column_name}: {$value}";
                }
            }
        }

        return $found;
    });
    expect($found)->toBe([]);

    // 3. Log: l'evento saltato è registrato, senza i suoi campi.
    expect(collect($logs)->contains(fn (string $line) => str_contains($line, 'calendar.events_skipped')))->toBeTrue();
    foreach ($logs as $line) {
        foreach (AIRBNB_GUEST_VALUES as $value) {
            expect(stripos($line, $value))->toBeFalse("log con {$value}: {$line}");
        }
    }

    // 4. Pannello: calendario, calendari esterni e giri di sincronizzazione.
    $owner = panelUser($fx['tenant']);
    actingAsPanelUser($this, $owner['user']);
    $responses = [
        panelGet($this, "/api/v1/admin/calendar?unit_id={$fx['unit']}&from=".futureDay(0).'&to='.futureDay(60))->assertOk(),
        panelGet($this, "/api/v1/admin/units/{$fx['unit']}/external-calendars")->assertOk(),
        panelGet($this, "/api/v1/admin/external-calendars/{$fx['calendar']->id}/runs")->assertOk(),
        panelGet($this, '/api/v1/admin/conflicts')->assertOk(),
    ];
    expect($responses[0]->getContent())->toContain('Reserved');

    foreach ($responses as $response) {
        foreach (AIRBNB_GUEST_VALUES as $value) {
            expect(stripos((string) $response->getContent(), $value))->toBeFalse("pannello con {$value}");
        }
    }
});
