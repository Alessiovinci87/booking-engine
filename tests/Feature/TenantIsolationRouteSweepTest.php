<?php

use App\Domain\Calendar\Enums\ChannelSource;
use App\Domain\Calendar\IcsFeedLifecycle;
use App\Domain\Inventory\InventoryService;
use App\Domain\Inventory\Models\Unit;
use App\Domain\Payments\Models\Refund;
use App\Domain\Reservations\CancellationRefund;
use App\Domain\Reservations\Enums\ReservationStatus;
use App\Domain\Reservations\LegalAcceptance;
use App\Domain\Reservations\StayRange;
use App\Domain\Tenancy\Models\User;
use App\Domain\Tenancy\Offboarding\OffboardingService;
use App\Domain\Tenancy\Support\SupportAccessService;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use PragmaRX\Google2FA\Google2FA;

/*
 * Verifica pre-pilota (8b, AC11, I5): un utente del tenant A non vede né modifica nulla del tenant B,
 * su OGNI rotta del pannello (catalogo delle rotte, non un elenco scritto a mano). Per ogni rotta
 * admin con parametri si usano gli ID veri di B (struttura, unità, foto, stagione, blocco,
 * prenotazione, rimborso, ospite, calendario, evento, feed, conflitto, preventivo, accesso di
 * supporto, export): la risposta deve essere 404 NOT_FOUND. Le rotte di elenco di A non devono
 * contenere ID di B. Alla fine tutte le righe di B (ogni tabella con tenant_id) sono identiche.
 * Una rotta nuova senza parametro noto fa fallire il test: va aggiunta qui.
 */

/** Impronta di tutte le righe del tenant in ogni tabella con tenant_id (con RLS, nel suo contesto). */
function tenantFingerprint(string $tenantId): array
{
    $tables = collect(DB::select("select table_name from information_schema.columns where table_schema = 'public' and column_name = 'tenant_id' order by table_name"))
        ->pluck('table_name')->unique()->values();

    return inTenant($tenantId, fn () => $tables->mapWithKeys(fn (string $table): array => [
        $table => DB::selectOne("select count(*) as n, md5(coalesce(string_agg(t::text, '|' order by t::text), '')) as h from \"{$table}\" t where tenant_id = ?", [$tenantId]),
    ])->map(fn ($row): string => $row->n.':'.$row->h)->all());
}

/** Tenant B con una risorsa per ogni parametro di rotta del pannello. */
function victimTenant(): array
{
    $b = bookableTenant('REQUEST');
    $t = $b['tenant'];

    $awaiting = reservationIn($b, ReservationStatus::AWAITING_APPROVAL, '[2027-07-10,2027-07-14)');
    // Unità REQUEST (calendari esterni ammessi, I12): il pagamento porta in attesa, poi approvazione.
    $confirmed = inTenant($t, fn () => machine()->approve(reservationIn($b, ReservationStatus::AWAITING_APPROVAL, '[2027-06-01,2027-06-05)')));
    $toRefund = inTenant($t, fn () => machine()->approve(reservationIn($b, ReservationStatus::AWAITING_APPROVAL, '[2027-06-10,2027-06-14)')));
    $toRefund = reloadReservation($b, $toRefund->id);
    inTenant($t, fn () => machine()->cancel($toRefund, CancellationRefund::for($toRefund, null), null, null));
    $refund = inTenant($t, fn () => Refund::query()->sole());

    $calendar = createCalendar($t, $b['unit']);
    $event = createExternalEventRow($t, $b['unit'], '[2027-10-01,2027-10-04)');
    $conflict = createConflictRow($t, $b['unit'], '[2027-10-10,2027-10-12)');
    $feed = createFeed($t, $b['unit'], 'BOOKING');
    $quote = quoteFor($b, ['stay' => '[2027-11-15,2027-11-20)']);

    [$photo, $season] = inTenant($t, function () use ($t, $b): array {
        $photo = uuid7();
        DB::table('unit_photos')->insert([
            'id' => $photo, 'tenant_id' => $t, 'unit_id' => $b['unit'], 'disk' => 'local', 'path' => 'units/b/0.webp',
            'mime_type' => 'image/webp', 'size_bytes' => 10, 'position' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $season = uuid7();
        DB::table('season_rules')->insert([
            'id' => $season, 'tenant_id' => $t, 'rate_plan_id' => DB::table('rate_plans')->where('unit_id', $b['unit'])->value('id'),
            'name' => 'B', 'nightly_cents' => 100, 'date_range' => '[2027-11-01,2027-11-10)', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$photo, $season];
    });

    $block = inTenant($t, fn () => app(InventoryService::class)->acquireBlock(Unit::query()->findOrFail($b['unit']), StayRange::of('2027-12-01', '2027-12-05'), 'Manutenzione'));

    $operator = User::query()->findOrFail(createUserRow());
    $operator->forceFill([
        'password_hash' => app(Hasher::class)->make(TEST_PANEL_PASSWORD), 'is_platform_operator' => true,
        'mfa_secret_encrypted' => app(Google2FA::class)->generateSecretKey(32), 'mfa_enabled_at' => now(),
    ])->save();
    $grant = app(SupportAccessService::class)->open($t, $operator->refresh(), 'Verifica isolamento', 1);

    $export = inTenant($t, fn () => app(OffboardingService::class)->requestExport(null));

    return [
        'fx' => $b,
        'params' => [
            'property' => $b['property'], 'unit' => $b['unit'], 'photo' => $photo, 'season' => $season, 'block' => $block->id,
            'reservation' => $awaiting->id, 'refund' => $refund->id, 'guest' => $confirmed->guest_id, 'calendar' => $calendar->id,
            'event' => $event, 'feed' => $feed->id, 'conflict' => $conflict, 'quote' => $quote->id, 'grant' => $grant->id,
            'export' => $export->id,
            // Non è una risorsa: formato del QR (10.5); la rotta si controlla con la struttura di B.
            'format' => 'png',
            // Rotte dell'area della piattaforma (M11, ADR-0023): per il proprietario di A sono 404 anche con lo slug di B.
            'slug' => $b['slug'],
            // Amministratori della piattaforma (12.8, ADR-0024): per il proprietario di A sono 404.
            'userId' => uuid7(),
        ],
        'ids' => [$b['property'], $b['unit'], $awaiting->id, $confirmed->id, $toRefund->id, $refund->id, $confirmed->guest_id,
            $calendar->id, $event, $conflict, $feed->id, $quote->id, $grant->id, $export->id, $photo, $season, $block->id],
    ];
}

/** @return list<RoutingRoute> */
function panelRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $r): bool => str_starts_with($r->uri(), 'api/v1/admin/') && ! str_starts_with($r->uri(), 'api/v1/admin/auth/'))
        ->values()->all();
}

it('ogni rotta del pannello con ID del tenant B risponde 404 e non cambia nulla di B', function () {
    fakeCalendarHttp(); // nessuna rete: gli URL di prova risolvono su un indirizzo pubblico finto
    $victim = victimTenant();
    $before = tenantFingerprint($victim['fx']['tenant']);

    $a = bookableTenant();
    signedInOwner($this, $a['tenant'], passwordConfirmed: true);

    $checked = [];
    $leaks = [];

    foreach (panelRoutes() as $route) {
        $names = $route->parameterNames();

        // Senza parametri, o con il solo formato del file (QR della pagina del gestore, 11.5): nessuna
        // risorsa di B da indicare; quelle rotte restituiscono solo dati di A (TenantPageTest).
        if (array_diff($names, ['format']) === []) {
            continue;
        }

        $uri = '/'.$route->uri();
        foreach ($names as $name) {
            expect(array_key_exists($name, $victim['params']))->toBeTrue("parametro {{$name}} di {$route->getName()} senza risorsa di B nel test");
            $uri = str_replace("{{$name}}", $victim['params'][$name], $uri);
        }

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $headers = ['Referer' => TEST_PANEL_ORIGIN.'/app', 'Idempotency-Key' => uuid7(), 'If-Match' => '"1"', 'Accept' => 'application/json'];
            // Corpo valido per ogni rotta, così la richiesta supera la validazione e arriva alla ricerca della risorsa.
            $body = ['notes' => 'Prova isolamento', 'resolution' => 'RELOCATED', 'reason' => 'Prova isolamento', 'refund_cents' => 0,
                'amount_cents' => 100, 'method' => 'BANK_TRANSFER', 'nightly_cents' => 100, 'channel' => 'link',
                'order' => [$victim['params']['photo']], 'source' => 'AIRBNB', 'url' => 'https://ical.example.com/x.ics',
                'note' => 'Rimborsato in contanti', 'deadline_hours' => 12, 'destination' => 'AIRBNB', 'step' => 'booking_export',
                'check_in' => '2027-03-01', 'check_out' => '2027-03-05', 'adults' => 2, 'children' => 0, 'sales_suspended' => true,
                'name' => 'Prova', 'base_occupancy' => 2, 'max_occupancy' => 4, 'base_nightly_cents' => 10000,
                'date_range' => ['from' => '2027-03-01', 'to' => '2027-03-05'], 'start_date' => '2027-03-01', 'end_date' => '2027-03-05'];

            $response = $this->flushHeaders()->withHeaders($headers)->json($method, $uri, $method === 'GET' ? [] : $body);
            $checked[] = "{$method} {$route->getName()}";

            if ($response->status() !== 404 || $response->json('error.code') !== 'NOT_FOUND') {
                // Il download dell'export è firmato: senza firma valida 403 prima di cercare l'export (sotto, con firma).
                if ($route->getName() === 'admin.tenant.exports.download' && $response->status() === 403) {
                    continue;
                }
                // Conferma di rimozione di un canale: risponde 409 se il tenant di A non è in uscita, prima di
                // cercare il feed (dipende solo dallo stato di A, non rivela nulla di B). Con A in uscita: test sotto.
                if ($route->getName() === 'admin.tenant.offboarding.confirm-removed' && $response->json('error.code') === 'TENANT_NOT_OFFBOARDING') {
                    continue;
                }
                $leaks[] = "{$method} {$route->getName()} → {$response->status()} {$response->json('error.code')}";
            }

            foreach ($victim['ids'] as $id) {
                if (str_contains((string) $response->getContent(), $id)) {
                    $leaks[] = "{$method} {$route->getName()} restituisce l'ID {$id} di B";
                }
            }
        }
    }

    expect($leaks)->toBe([])
        ->and(count($checked))->toBeGreaterThan(50)
        ->and(tenantFingerprint($victim['fx']['tenant']))->toBe($before);
});

it('le rotte di elenco e le POST senza parametri del tenant A non mostrano né toccano dati di B', function () {
    $victim = victimTenant();
    $before = tenantFingerprint($victim['fx']['tenant']);

    $a = bookableTenant();
    reservationIn($a, ReservationStatus::CONFIRMED, '[2027-06-01,2027-06-05)');
    signedInOwner($this, $a['tenant'], passwordConfirmed: true);

    $leaks = [];
    foreach (panelRoutes() as $route) {
        if ($route->parameterNames() !== [] || ! in_array('GET', $route->methods(), true)) {
            continue;
        }

        $query = ['unit_id' => $victim['params']['unit'], 'from' => '2027-07-01', 'to' => '2027-12-31', 'property_id' => $victim['params']['property']];
        $response = $this->flushHeaders()->withHeaders(['Referer' => TEST_PANEL_ORIGIN.'/app'])->get('/'.$route->uri().'?'.http_build_query($query), ['Accept' => 'application/json']);

        foreach ($victim['ids'] as $id) {
            if (str_contains((string) $response->getContent(), $id)) {
                $leaks[] = "GET {$route->getName()} restituisce l'ID {$id} di B";
            }
        }
        if ($response->status() >= 500) {
            $leaks[] = "GET {$route->getName()} → {$response->status()}";
        }
    }

    // POST senza parametri che ricevono un ID di B nel corpo.
    $stay = ['check_in' => '2027-10-20', 'check_out' => '2027-10-25', 'adults' => 2];
    panelPost($this, '/api/v1/admin/reservations', ['unit_id' => $victim['params']['unit'], ...$stay, 'children' => 0, 'locale' => 'it', 'guest' => ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'x@example.test', 'phone' => '+39 333 1111111', 'country_code' => 'IT']])
        ->assertNotFound();
    panelPost($this, '/api/v1/admin/quotes', ['unit_id' => $victim['params']['unit'], ...$stay])->assertNotFound();

    expect($leaks)->toBe([])
        ->and(tenantFingerprint($victim['fx']['tenant']))->toBe($before);
});

it('il link firmato di un export di B non scarica nulla per un utente di A', function () {
    $victim = victimTenant();
    $a = bookableTenant();
    signedInOwner($this, $a['tenant'], passwordConfirmed: true);

    $path = URL::temporarySignedRoute('admin.tenant.exports.download', now()->addDay(), ['export' => $victim['params']['export']], absolute: false);

    $response = $this->flushHeaders()->withHeaders(['Referer' => TEST_PANEL_ORIGIN.'/app'])->get($path, ['Accept' => 'application/json']);
    expect($response->status())->toBe(404)
        ->and($response->headers->get('Content-Disposition'))->toBeNull();
});

/** Prenotazione dalla pagina ospite del tenant: codice e token di accesso. */
function publicBookingOf(object $test, array $fx, string $checkIn, string $checkOut): array
{
    $created = $test->flushHeaders()->withHeaders(['Idempotency-Key' => uuid7(), 'Accept-Language' => 'en'])
        ->postJson("/api/v1/public/{$fx['slug']}/{$fx['property_slug']}/reservations", [
            'unit_id' => $fx['unit'], 'check_in' => $checkIn, 'check_out' => $checkOut, 'adults' => 2, 'children' => 0,
            'guest' => ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => 'ada.'.substr(uuid7(), -6).'@example.test', 'phone' => '+44 20 7946 0000', 'country_code' => 'GB'],
            'locale' => 'en',
            'accepted_terms_version' => LegalAcceptance::version('https://example.test/termini'),
            'accepted_privacy_version' => LegalAcceptance::version('https://example.test/privacy'),
            'expected_total_cents' => 54000,
        ])->assertCreated();

    return ['code' => $created->json('reservation_code'), 'token' => $created->json('access_token')];
}

it('pagina ospite: il token di una prenotazione di B non apre una prenotazione di A, e viceversa', function () {
    $a = bookableTenant();
    $b = bookableTenant();
    $ra = publicBookingOf($this, $a, '2027-07-10', '2027-07-14');
    $rb = publicBookingOf($this, $b, '2027-07-10', '2027-07-14');

    $this->flushHeaders()->getJson("/api/v1/public/reservations/{$ra['code']}?token={$ra['token']}")->assertOk();
    $this->getJson("/api/v1/public/reservations/{$ra['code']}?token={$rb['token']}")->assertNotFound();
    $this->getJson("/api/v1/public/reservations/{$rb['code']}?token={$ra['token']}")->assertNotFound();
});

it('feed ICS via HTTP: il feed di A contiene solo le prenotazioni di A', function () {
    $a = bookableTenant();
    $b = bookableTenant();
    $mine = reservationIn($a, ReservationStatus::CONFIRMED, '[2027-07-10,2027-07-14)');
    $theirs = reservationIn($b, ReservationStatus::CONFIRMED, '[2027-07-20,2027-07-24)');
    $feed = inTenant($a['tenant'], fn () => app(IcsFeedLifecycle::class)->create(Unit::query()->findOrFail($a['unit']), ChannelSource::AIRBNB));

    $ics = (string) $this->get("/ical/{$feed->token_encrypted}.ics")->assertOk()->getContent();

    expect($ics)->toContain('DTSTART;VALUE=DATE:20270710')
        ->not->toContain('20270720')
        ->not->toContain($theirs->id)
        ->not->toContain($theirs->code)
        ->and($ics)->not->toContain($mine->code);
});
