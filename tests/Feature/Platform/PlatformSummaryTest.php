<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * 12.9 — Riepilogo della piattaforma (ADR-0024): clienti per stato, strutture pubblicate, prenotazioni
 * dirette confermate del mese e del precedente (Europe/Rome, data di conferma), avvisi per cliente con soli
 * booleani e conteggi. I numeri vengono da app_platform_activity (SECURITY DEFINER, colonne numeriche);
 * nessuna risposta contiene dati personali, singole prenotazioni o ID degli ospiti.
 */

beforeEach(fn () => Carbon::setTestNow('2027-06-10 09:00:00'));
afterEach(fn () => Carbon::setTestNow());

/** Cliente con gestore (con o senza MFA), struttura pubblicata e unità. */
function summaryClient(string $slug, bool $ownerMfa = true, string $status = 'ACTIVE'): array
{
    $tenant = createTenantRow($slug, 'Cliente '.$slug);
    $owner = createUserRow('gestore.'.$slug.'@example.test');
    createMemberRow($tenant, $owner);

    if ($ownerMfa) {
        DB::table('users')->where('id', $owner)->update(['mfa_secret_encrypted' => 'x', 'mfa_enabled_at' => now()]);
    }

    $property = createPropertyRow($tenant, 'casa-'.$slug);
    inTenant($tenant, fn () => DB::table('properties')->where('id', $property)->update(['status' => 'PUBLISHED']));
    $unit = createUnitRow($tenant, $property);
    inTenant($tenant, fn () => DB::table('tenants')->where('id', $tenant)->update(['status' => $status]));

    return ['tenant' => $tenant, 'unit' => $unit, 'owner' => $owner, 'slug' => $slug];
}

function summaryDirectReservation(array $c, string $confirmedAt, int $cents, array $overrides = []): array
{
    static $week = 0;
    $week++;
    $guest = createGuestRow($c['tenant'], ['first_name' => 'Ospitesegreto', 'last_name' => 'Cognomesegreto', 'email' => 'ospite.segreto@example.test']);
    $from = Carbon::parse('2027-09-01')->addWeeks($week);
    $row = reservationRow($c['tenant'], $c['unit'], $guest, array_merge([
        'channel' => 'DIRECT_WEB', 'confirmation_kind' => 'ONLINE_PAYMENT', 'contract_total_cents' => $cents,
        'deposit_due_cents' => intdiv($cents, 10) * 3, 'balance_due_cents' => $cents - intdiv($cents, 10) * 3,
        'confirmed_at' => $confirmedAt, 'stay' => '['.$from->toDateString().','.$from->copy()->addDays(2)->toDateString().')',
    ], $overrides));
    inTenant($c['tenant'], fn () => DB::table('reservations')->insert($row));

    return $row;
}

it('totali e stati: clienti per stato, strutture, prenotazioni dirette del mese e del precedente', function () {
    $a = summaryClient('cliente-a');
    $b = summaryClient('cliente-b', ownerMfa: false);
    summaryClient('cliente-c', status: 'SUSPENDED');
    summaryClient('cliente-d', status: 'OFFBOARDING');
    summaryClient('cliente-e', status: 'CLOSED');

    // Giugno (Europe/Rome): il 1° giugno alle 00:30 di Roma è ancora il 31 maggio in UTC.
    summaryDirectReservation($a, '2027-05-31 22:30:00+00', 30000);
    summaryDirectReservation($a, '2027-06-09 10:00:00+00', 12000);
    summaryDirectReservation($b, '2027-06-02 10:00:00+00', 8000);
    // Maggio: il 31 maggio alle 23:59 di Roma.
    summaryDirectReservation($a, '2027-05-31 21:59:00+00', 45000);
    // Non contano: cancellata, manuale, aprile, mese successivo.
    summaryDirectReservation($a, '2027-06-03 10:00:00+00', 99900, ['status' => 'CANCELLED', 'cancelled_at' => '2027-06-04 10:00:00+00']);
    summaryDirectReservation($a, '2027-06-03 10:00:00+00', 99900, ['channel' => 'MANUAL', 'confirmation_kind' => 'ADMINISTRATIVE']);
    summaryDirectReservation($a, '2027-04-20 10:00:00+00', 99900);
    summaryDirectReservation($a, '2027-07-01 10:00:00+00', 99900);

    actingAsPanelUser($this, platformAdmin());
    $data = panelGet($this, '/api/v1/admin/platform/summary')->assertOk()->json('data');

    expect($data['clients'])->toBe(['invited' => 1, 'active' => 1, 'suspended' => 1, 'offboarding' => 1])
        ->and($data['published_properties'])->toBe(4)
        ->and($data['direct_bookings']['month'])->toBe(['month' => '2027-06', 'count' => 3, 'total_cents' => 50000])
        ->and($data['direct_bookings']['previous'])->toBe(['month' => '2027-05', 'count' => 1, 'total_cents' => 45000]);
});

it('avvisi per cliente: Stripe, DPA, invito in scadenza, calendari non sincronizzati, conflitti aperti', function () {
    $ok = summaryClient('cliente-in-regola');
    inTenant($ok['tenant'], fn () => DB::table('stripe_accounts')->insert([
        'id' => uuid7(), 'tenant_id' => $ok['tenant'], 'stripe_account_id' => 'acct_ok', 'charges_enabled' => true, 'payouts_enabled' => true,
        'details_submitted' => true, 'created_at' => now(), 'updated_at' => now(),
    ]));

    $c = summaryClient('cliente-avvisi', ownerMfa: false);
    inTenant($c['tenant'], fn () => DB::table('tenants')->where('id', $c['tenant'])->update(['dpa_signed_at' => null, 'dpa_version' => null]));
    $member = inTenant($c['tenant'], fn () => DB::table('tenant_members')->value('id'));
    inTenant($c['tenant'], fn () => DB::table('tenant_invitations')->insert([
        'id' => uuid7(), 'tenant_id' => $c['tenant'], 'member_id' => $member, 'user_id' => $c['owner'], 'token_hash' => hash('sha256', 'x'),
        'token_encrypted' => 'cifrato', 'expires_at' => now()->addHours(10), 'created_at' => now()->subHours(62), 'updated_at' => now(),
    ]));
    foreach (['UNHEALTHY', 'DEGRADED', 'ACTIVE'] as $i => $status) {
        $calendar = createCalendar($c['tenant'], $c['unit'], 'BOOKING', "https://ical.example.com/{$i}.ics");
        inTenant($c['tenant'], fn () => DB::table('external_calendars')->where('id', $calendar->id)->update(['status' => $status]));
    }
    createConflictRow($c['tenant'], $c['unit'], '[2027-08-01,2027-08-03)');
    createConflictRow($c['tenant'], $c['unit'], '[2027-08-05,2027-08-07)', 'INVESTIGATING');
    createConflictRow($c['tenant'], $c['unit'], '[2027-08-09,2027-08-11)', 'RESOLVED');

    actingAsPanelUser($this, platformAdmin());
    $alerts = collect(panelGet($this, '/api/v1/admin/platform/summary')->assertOk()->json('data.alerts'));

    expect($alerts->firstWhere('slug', 'cliente-in-regola'))->toBeNull()
        ->and($alerts->firstWhere('slug', 'cliente-avvisi'))->toBe([
            'slug' => 'cliente-avvisi',
            'name' => 'Cliente cliente-avvisi',
            'stripe_missing' => true,
            'dpa_missing' => true,
            'invitation_expiring' => true,
            'calendars_unsynced' => 2,
            'conflicts_open' => 2,
        ]);
});

it('nessuna risposta contiene dati personali, singole prenotazioni o ID di ospiti', function () {
    $a = summaryClient('cliente-privacy');
    $reservation = summaryDirectReservation($a, '2027-06-05 10:00:00+00', 20000);
    createConflictRow($a['tenant'], $a['unit'], '[2027-08-01,2027-08-03)');

    actingAsPanelUser($this, platformAdmin());
    $body = panelGet($this, '/api/v1/admin/platform/summary')->assertOk()->getContent();

    foreach (['@', 'Ospitesegreto', 'Cognomesegreto', $reservation['id'], $reservation['code'], $reservation['guest_id'], $a['owner'], $a['tenant'], $a['unit']] as $forbidden) {
        expect($body)->not->toContain($forbidden);
    }
});

it('catalogo: app_platform_activity restituisce solo l\'ID del tenant e colonne numeriche', function () {
    $columns = DB::select(<<<'SQL'
        select a.name, t.typname as type
        from pg_proc p,
             unnest(p.proargnames, p.proallargtypes::oid[], p.proargmodes::text[]) as a(name, type_oid, mode)
             join pg_type t on t.oid = a.type_oid
        where p.proname = 'app_platform_activity' and a.mode = 't'
        SQL);
    $types = collect($columns)->mapWithKeys(fn (object $c): array => [$c->name => $c->type])->all();

    expect($types)->toBe([
        'tenant_id' => 'uuid',
        'direct_month_count' => 'int4',
        'direct_month_cents' => 'int8',
        'direct_previous_count' => 'int4',
        'direct_previous_cents' => 'int8',
        'calendars_unsynced' => 'int4',
        'conflicts_open' => 'int4',
    ]);

    $definer = DB::selectOne("select p.prosecdef, pg_get_userbyid(p.proowner) as owner from pg_proc p where p.proname = 'app_platform_activity'");
    expect($definer->prosecdef)->toBeTrue()
        ->and($definer->owner)->toBe('app_migrator');
});

it('isolamento: un gestore non vede il riepilogo', function () {
    signedInOwner($this);
    panelGet($this, '/api/v1/admin/platform/summary')->assertNotFound();
});
