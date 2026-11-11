<?php

use App\Domain\Tenancy\Models\User;
use Illuminate\Support\Facades\DB;

/*
 * 11.2 — Pagina "Clienti" (ADR-0023 punti 2–4): elenco con lo stato di ogni cliente (gestore, Stripe,
 * strutture pubblicate, accordo sui dati) da app_platform_clients(), senza dati degli ospiti; "Nuovo
 * cliente" con ri-autenticazione, controllo di slug ed email, audit con l'amministratore come autore e
 * senza email. L'area non apre il contesto di un tenant per leggere (RLS intatta).
 */

const PLATFORM_CLIENT_KEYS = ['slug', 'name', 'status', 'created_at', 'owner', 'stripe_connected', 'published_properties', 'dpa'];

function newClientPayload(array $overrides = []): array
{
    return [
        'name' => 'Case al Mare',
        'owner_email' => 'gestore-nuovo@example.test',
        'slug' => 'case-al-mare',
        ...$overrides,
    ];
}

it('elenca i clienti con lo stato e solo i campi previsti', function () {
    $owner = panelUser();
    $slug = tenantSlug($owner['tenant']);
    actingAsPanelUser($this, platformAdmin());

    $response = panelGet($this, '/api/v1/admin/platform/clients')->assertOk();
    $row = collect($response->json('data'))->firstWhere('slug', $slug);

    expect($row)->not->toBeNull()
        ->and(array_keys($row))->toEqualCanonicalizing(PLATFORM_CLIENT_KEYS)
        ->and($row['owner'])->toBe(['email' => $owner['user']->email, 'status' => 'ACTIVE', 'invitation_expires_at' => null])
        ->and($row['stripe_connected'])->toBeFalse()
        ->and($row['published_properties'])->toBe(0)
        ->and($row['dpa'])->toMatchArray(['version' => 'test-1'])
        ->and(array_keys($row['dpa']))->toEqualCanonicalizing(['signed_at', 'version']);

    panelGet($this, '/api/v1/admin/platform/clients/'.$slug)->assertOk()->assertJsonPath('data.slug', $slug);
    panelGet($this, '/api/v1/admin/platform/clients/non-esiste')->assertNotFound();
});

it('crea il cliente con il gestore da attivare, audit dell\'amministratore senza email', function () {
    $admin = platformAdmin();
    actingAsPanelUser($this, $admin, passwordConfirmed: true);

    panelPost($this, '/api/v1/admin/platform/clients', newClientPayload(['owner_email' => '  Gestore-Nuovo@example.test ']))
        ->assertCreated()
        ->assertJsonPath('data.slug', 'case-al-mare')
        ->assertJsonPath('data.name', 'Case al Mare')
        ->assertJsonPath('data.owner.status', 'INVITED')
        ->assertJsonPath('data.dpa', null)
        ->assertJsonPath('data.published_properties', 0);

    $owner = User::query()->where('email', 'gestore-nuovo@example.test')->firstOrFail();
    expect($owner->mfa_enabled_at)->toBeNull()
        ->and($owner->is_platform_admin)->toBeFalse()
        ->and(password_verify(TEST_PANEL_PASSWORD, $owner->password_hash))->toBeFalse();

    $tenantId = DB::selectOne('select app_tenant_by_slug(?) as id', ['case-al-mare'])->id;
    $audit = inTenant($tenantId, fn () => DB::table('audit_log')->where('tenant_id', $tenantId)->get()->all());

    expect(collect($audit)->pluck('action')->all())->toContain('tenant.created', 'tenant_member.created', 'tenant.invitation_sent')
        ->and(collect($audit)->every(fn (object $row) => $row->actor_type === 'USER' && $row->actor_id === $admin->id))->toBeTrue()
        ->and(json_encode($audit))->not->toContain('gestore-nuovo');

    // L'amministratore non diventa membro del nuovo cliente.
    $members = inTenant($tenantId, fn () => DB::table('tenant_members')->where('tenant_id', $tenantId)->pluck('user_id')->all());
    expect($members)->toBe([$owner->id]);
});

it('la creazione chiede la password confermata', function () {
    actingAsPanelUser($this, platformAdmin());

    panelPost($this, '/api/v1/admin/platform/clients', newClientPayload())
        ->assertForbidden()
        ->assertJsonPath('error.code', 'REAUTH_REQUIRED');

    expect(User::query()->where('email', 'gestore-nuovo@example.test')->exists())->toBeFalse();
});

it('rifiuta slug o email già usati e formati non validi', function () {
    $existing = panelUser();
    $slug = tenantSlug($existing['tenant']);
    actingAsPanelUser($this, platformAdmin(), passwordConfirmed: true);

    panelPost($this, '/api/v1/admin/platform/clients', newClientPayload(['slug' => $slug]))
        ->assertStatus(409)->assertJsonPath('error.code', 'TENANT_SLUG_TAKEN');
    panelPost($this, '/api/v1/admin/platform/clients', newClientPayload(['owner_email' => strtoupper($existing['user']->email)]))
        ->assertStatus(409)->assertJsonPath('error.code', 'USER_EMAIL_TAKEN');

    foreach (['-inizia', 'finisce-', 'Maiuscole', 'ab', 'con spazio', str_repeat('a', 64)] as $bad) {
        panelPost($this, '/api/v1/admin/platform/clients', newClientPayload(['slug' => $bad]))
            ->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    panelPost($this, '/api/v1/admin/platform/clients', newClientPayload(['name' => str_repeat('x', 201)]))->assertStatus(400);
    panelPost($this, '/api/v1/admin/platform/clients', newClientPayload(['owner_email' => 'non-una-email']))->assertStatus(400);

    expect(User::query()->where('email', 'gestore-nuovo@example.test')->exists())->toBeFalse();
});

it('controlla formato e disponibilità dello slug', function () {
    $slug = tenantSlug(createTenantRow());
    actingAsPanelUser($this, platformAdmin());

    panelGet($this, '/api/v1/admin/platform/slug-availability?slug=libero-123')
        ->assertOk()->assertExactJson(['slug' => 'libero-123', 'valid' => true, 'available' => true]);
    panelGet($this, '/api/v1/admin/platform/slug-availability?slug='.$slug)
        ->assertOk()->assertJson(['valid' => true, 'available' => false]);
    panelGet($this, '/api/v1/admin/platform/slug-availability?slug=No_Valido')
        ->assertOk()->assertJson(['valid' => false, 'available' => false]);
});

it('i clienti sono 404 per proprietari e operatori di supporto', function (bool $operator) {
    $member = panelUser();
    $member['user']->forceFill(['is_platform_operator' => $operator])->save();
    actingAsPanelUser($this, $member['user'], passwordConfirmed: true);

    panelGet($this, '/api/v1/admin/platform/clients')->assertNotFound();
    panelGet($this, '/api/v1/admin/platform/clients/'.tenantSlug($member['tenant']))->assertNotFound();
    panelGet($this, '/api/v1/admin/platform/slug-availability?slug=libero')->assertNotFound();
    panelPost($this, '/api/v1/admin/platform/clients', newClientPayload())->assertNotFound();

    expect(User::query()->where('email', 'gestore-nuovo@example.test')->exists())->toBeFalse();
})->with(['proprietario' => false, 'operatore di supporto' => true]);

it('l\'area non lascia aperto il contesto di un tenant: fuori contesto RLS non mostra righe', function () {
    panelUser();
    actingAsPanelUser($this, platformAdmin(), passwordConfirmed: true);

    panelGet($this, '/api/v1/admin/platform/clients')->assertOk();
    panelPost($this, '/api/v1/admin/platform/clients', newClientPayload())->assertCreated();

    $setting = DB::selectOne("select coalesce(current_setting('app.tenant_id', true), '') as t")->t;

    expect(DB::table('tenants')->count())->toBe(0)
        ->and(DB::table('tenant_members')->count())->toBe(0)
        ->and($setting)->toBe('');
});

it('la funzione dell\'elenco clienti è riservata ad app_runtime', function () {
    $grants = collect(DB::select("select grantee from information_schema.routine_privileges where routine_name = 'app_platform_clients' and privilege_type = 'EXECUTE'"))->pluck('grantee')->all();

    expect($grants)->toContain('app_runtime')->not->toContain('PUBLIC')->not->toContain('app_admin_ops');
});
