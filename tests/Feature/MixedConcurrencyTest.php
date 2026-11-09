<?php

use App\Domain\Quotes\QuoteLinks;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/*
 * Verifica pre-pilota (8a, AC5, I1, I21): 20 processi PHP veri chiedono insieme le stesse notti della
 * stessa unità per strade diverse: 5 prenotazioni dirette dell'ospite, 5 accettazioni di 5 preventivi
 * diversi, 5 blocchi manuali e 5 prenotazioni manuali del gestore. Ne vince una sola; le altre 19
 * ricevono 409 DATES_UNAVAILABLE. Resta una sola occupazione attiva e i preventivi perdenti non
 * restano bloccati in IN_CHECKOUT né consumano tentativi.
 */

beforeEach(function () {
    $this->setup = committedTenantWithUnit(['booking_mode' => 'INSTANT', 'min_nights' => 1]);
});

afterEach(function () {
    deleteCommittedTenant($this->setup['tenant']);
});

it('20 richieste miste in parallelo (diretta, preventivo, blocco, manuale): una sola occupazione', function () {
    $tenant = $this->setup['tenant'];
    $unit = $this->setup['unit'];
    $db = DB::connection(committedConnection('pgsql', $tenant));
    $now = now();
    $policy = uuid7();

    $db->table('rate_plans')->insert(['id' => uuid7(), 'tenant_id' => $tenant, 'unit_id' => $unit, 'name' => 'Base', 'base_nightly_cents' => 12000, 'currency' => 'EUR', 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
    $db->table('cancellation_policies')->insert(['id' => $policy, 'tenant_id' => $tenant, 'property_id' => $this->setup['property'], 'code' => 'FLEXIBLE_7D', 'created_at' => $now, 'updated_at' => $now]);
    $db->table('properties')->where('id', $this->setup['property'])->update(['status' => 'PUBLISHED', 'default_cancellation_policy_id' => $policy]);
    $db->table('stripe_accounts')->insert(['id' => uuid7(), 'tenant_id' => $tenant, 'stripe_account_id' => 'acct_conc_'.substr(uuid7(), -10), 'charges_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);

    $night = fn (string $date): array => ['kind' => 'NIGHT', 'date' => $date, 'quantity' => 1, 'unit_amount_cents' => 12000, 'amount_cents' => 12000, 'season_id' => null];
    $tokens = [];
    $quoteIds = [];
    for ($i = 0; $i < 5; $i++) {
        $token = QuoteLinks::newToken();
        $quoteIds[] = $id = uuid7();
        $tokens[] = $token;
        $db->table('quotes')->insert([
            'id' => $id, 'tenant_id' => $tenant, 'unit_id' => $unit, 'stay' => '[2027-08-10,2027-08-13)', 'adults' => 2,
            'computed_total_cents' => 36000, 'discount_cents' => 0, 'final_total_cents' => 36000,
            'price_lines' => json_encode([$night('2027-08-10'), $night('2027-08-11'), $night('2027-08-12')]),
            'booking_mode_snapshot' => 'INSTANT', 'payment_mode_snapshot' => 'FULL', 'expires_at' => $now->copy()->addDay(),
            'public_token_encrypted' => Crypt::encryptString($token), 'public_token_hash' => QuoteLinks::hash($token), 'status' => 'SENT', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    $stay = [$tenant, $unit, '2027-08-10', '2027-08-13'];
    $jobs = [];
    for ($i = 0; $i < 5; $i++) {
        $jobs[] = ['start-checkout.php', $stay];
        $jobs[] = ['accept-quote.php', [$tenant, $tokens[$i]]];
        $jobs[] = ['acquire-block.php', $stay];
        $jobs[] = ['create-manual.php', $stay];
    }

    $results = runConcurrentlyEach($jobs);

    $codes = collect($results)->map(fn (array $r) => $r['ok'] ? 'OK' : $r['code'])->countBy()->sortKeys()->all();
    expect($codes)->toBe(['DATES_UNAVAILABLE' => 19, 'OK' => 1], json_encode($results));

    expect($db->table('inventory_occupancies')->where('unit_id', $unit)->where('status', 'ACTIVE')->count())->toBe(1)
        ->and($db->table('reservations')->where('unit_id', $unit)->count())->toBeLessThanOrEqual(1);

    // Preventivi: al massimo uno ha un tentativo attivo; i perdenti restano SENT, senza tentativi consumati.
    $quotes = $db->table('quotes')->whereIn('id', $quoteIds)->get(['status', 'checkout_attempts', 'active_reservation_id']);
    $winners = $quotes->where('status', 'IN_CHECKOUT');
    expect($winners->count())->toBeLessThanOrEqual(1)
        ->and($quotes->where('status', 'SENT')->every(fn ($q) => $q->checkout_attempts === 0 && $q->active_reservation_id === null))->toBeTrue()
        ->and($quotes->whereNotIn('status', ['SENT', 'IN_CHECKOUT'])->count())->toBe(0);
});
