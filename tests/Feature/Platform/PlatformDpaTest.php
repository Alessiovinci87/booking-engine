<?php

use App\Domain\Tenancy\Models\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * 11.4 — DPA dalla pagina del cliente (ADR-0023 punto 5): stessa logica di `tenant:dpa`, con
 * ri-autenticazione, validazione di versione e data, audit con l'amministratore come autore; solo per gli
 * amministratori della piattaforma.
 */

beforeEach(fn () => Carbon::setTestNow('2027-05-27 10:00:00'));
afterEach(fn () => Carbon::setTestNow());

function clientWithoutDpa(): array
{
    $tenant = createTenantRow('cliente-senza-dpa');
    inTenant($tenant, fn () => DB::table('tenants')->update(['dpa_signed_at' => null, 'dpa_version' => null]));

    return ['tenant' => $tenant, 'slug' => 'cliente-senza-dpa'];
}

it('registra il DPA dalla pagina del cliente, con audit dell\'amministratore', function () {
    $c = clientWithoutDpa();
    $admin = platformAdmin();
    actingAsPanelUser($this, $admin, passwordConfirmed: true);

    panelGet($this, '/api/v1/admin/platform/clients/cliente-senza-dpa')->assertOk()->assertJsonPath('data.dpa', null);

    panelPost($this, '/api/v1/admin/platform/clients/cliente-senza-dpa/dpa', ['version' => ' 2027-01 ', 'signed_at' => '2027-05-20'])
        ->assertOk()
        ->assertJsonPath('data.dpa', ['signed_at' => '2027-05-20', 'version' => '2027-01']);

    $tenant = inTenant($c['tenant'], fn () => DB::table('tenants')->first());
    expect($tenant->dpa_version)->toBe('2027-01')
        ->and(Carbon::parse($tenant->dpa_signed_at)->toDateString())->toBe('2027-05-20');

    $audit = inTenant($c['tenant'], fn () => AuditLog::query()->where('action', 'tenant.dpa_recorded')->get());
    expect($audit)->toHaveCount(1)
        ->and($audit[0]->actor_type->value)->toBe('USER')
        ->and($audit[0]->actor_id)->toBe($admin->id)
        ->and($audit[0]->changes['dpa_version'])->toEqual(['from' => null, 'to' => '2027-01']);

    // Una nuova registrazione sostituisce la precedente; oggi è ammesso.
    panelPost($this, '/api/v1/admin/platform/clients/cliente-senza-dpa/dpa', ['version' => '2027-02', 'signed_at' => '2027-05-27'])
        ->assertOk()->assertJsonPath('data.dpa.version', '2027-02');
});

it('rifiuta versione vuota o troppo lunga e date non valide o nel futuro', function () {
    clientWithoutDpa();
    actingAsPanelUser($this, platformAdmin(), passwordConfirmed: true);
    $url = '/api/v1/admin/platform/clients/cliente-senza-dpa/dpa';

    foreach ([
        ['version' => '   ', 'signed_at' => '2027-05-20'],
        ['version' => str_repeat('v', 51), 'signed_at' => '2027-05-20'],
        ['version' => '2027-01', 'signed_at' => '20/05/2027'],
        ['version' => '2027-01', 'signed_at' => '2027-05-28'],
        ['version' => '2027-01'],
    ] as $body) {
        panelPost($this, $url, $body)->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    panelPost($this, '/api/v1/admin/platform/clients/non-esiste/dpa', ['version' => '1', 'signed_at' => '2027-05-20'])->assertNotFound();
});

it('chiede la password confermata ed è 404 per proprietari e operatori', function () {
    $c = clientWithoutDpa();
    actingAsPanelUser($this, platformAdmin());

    panelPost($this, '/api/v1/admin/platform/clients/cliente-senza-dpa/dpa', ['version' => '1', 'signed_at' => '2027-05-20'])
        ->assertForbidden()->assertJsonPath('error.code', 'REAUTH_REQUIRED');

    foreach ([false, true] as $operator) {
        $member = panelUser();
        $member['user']->forceFill(['is_platform_operator' => $operator])->save();
        app('auth')->forgetGuards();
        $this->flushSession();
        actingAsPanelUser($this, $member['user'], passwordConfirmed: true);

        panelPost($this, '/api/v1/admin/platform/clients/cliente-senza-dpa/dpa', ['version' => '1', 'signed_at' => '2027-05-20'])->assertNotFound();
    }

    expect(inTenant($c['tenant'], fn () => DB::table('tenants')->value('dpa_version')))->toBeNull();
});
