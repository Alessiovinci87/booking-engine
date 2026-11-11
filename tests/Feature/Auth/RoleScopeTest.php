<?php

use App\Domain\Tenancy\Enums\MemberRole;
use App\Domain\Tenancy\TenantProvisioning;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * Verifica pre-pilota (8c) e ADR-0020 (#100): permessi per ruolo. Solo OWNER viene creato e nessuna
 * rotta aggiunge membri o cambia ruolo; in più, negazione predefinita: ogni ruolo diverso da OWNER riceve
 * 403 FORBIDDEN su uscita, export, pagamenti e rimborsi, Stripe e accessi di supporto. La matrice dei
 * permessi vera arriverà con la gestione dei collaboratori.
 */

it('il provisioning crea solo il titolare (OWNER)', function () {
    $result = app(TenantProvisioning::class)->create('prova-ruoli-'.substr(uuid7(), -6), 'Prova ruoli', 'titolare.ruoli@example.test', 'Una-password-lunga-e-sicura-2026');

    $roles = inTenant($result['tenant']->id, fn () => DB::table('tenant_members')->pluck('role')->all());
    expect($roles)->toBe([MemberRole::OWNER->value]);
});

it('nessuna rotta permette di aggiungere membri o cambiarne il ruolo', function () {
    $uris = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $r): bool => array_intersect($r->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [])
        ->map(fn (RoutingRoute $r): string => $r->uri())
        // Invito del gestore (11.3, ADR-0023): riguarda solo il proprietario creato con il cliente, non
        // aggiunge membri e non cambia ruoli.
        ->reject(fn (string $uri): bool => in_array($uri, [
            'api/v1/admin/auth/invitation/accept',
            'api/v1/admin/platform/clients/{slug}/invitation',
            'api/v1/admin/platform/clients/{slug}/invitation/revoke',
            // Inviti degli amministratori della piattaforma (12.8, ADR-0024): permesso dell'area, nessuna
            // membership di tenant (PlatformAdminsTest verifica che non se ne creino).
            'api/v1/admin/platform/admins/{userId}/invitation',
        ], true));

    expect($uris->filter(fn (string $uri): bool => (bool) preg_match('/member|role|invit|team|users?\b/i', $uri))->values()->all())->toBe([]);
});

it('GET /admin/me restituisce il ruolo del membro', function () {
    signedInOwner($this);
    panelGet($this, '/api/v1/admin/me')->assertOk()->assertJsonPath('role', 'OWNER');
});

/** Rotte riservate al titolare (ADR-0020, #100): uscita, export, pagamenti e rimborsi, Stripe, supporto. */
const OWNER_ONLY_ROUTES = [
    'admin.reservations.cancel', 'admin.reservations.release-dates', 'admin.reservations.offline-payments', 'admin.reservations.recovery-link',
    'admin.refunds.index', 'admin.refunds.retry', 'admin.refunds.mark-offline', 'admin.disputes.index',
    'admin.tenant.offboarding', 'admin.tenant.offboarding.start', 'admin.tenant.offboarding.confirm-removed',
    'admin.tenant.export', 'admin.tenant.exports', 'admin.tenant.exports.download',
    'admin.guests.export', 'admin.exports.reservations',
    'admin.stripe.account', 'admin.stripe.onboarding-link',
    'admin.support-access.index', 'admin.support-access.revoke',
];

it('#100: le rotte riservate al titolare hanno il middleware owner dopo il contesto tenant, e solo quelle', function () {
    $withOwner = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $r): bool => in_array('owner', $r->gatherMiddleware(), true))
        ->map(fn (RoutingRoute $r): string => (string) $r->getName())->sort()->values()->all();
    expect($withOwner)->toBe(collect(OWNER_ONLY_ROUTES)->sort()->values()->all());

    foreach (OWNER_ONLY_ROUTES as $name) {
        $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();
        $tenant = collect($middleware)->search(fn (string $m): bool => $m === 'tenant' || str_starts_with($m, 'tenant:'));
        expect(array_search('owner', $middleware, true))->toBeGreaterThan($tenant, $name);
    }
});

it('#100: STAFF e MANAGER ricevono 403 FORBIDDEN su ogni rotta riservata al titolare', function (string $role) {
    $fx = bookableTenant();
    $member = panelUser($fx['tenant'], role: $role);
    actingAsPanelUser($this, $member['user'], passwordConfirmed: true);
    $failures = [];

    foreach (OWNER_ONLY_ROUTES as $name) {
        $route = Route::getRoutes()->getByName($name);
        $params = collect($route->parameterNames())->mapWithKeys(fn (string $p): array => [$p => uuid7()])->all();
        $uri = route($name, $params, false);
        $method = in_array('POST', $route->methods(), true) ? 'POST' : 'GET';
        $response = $method === 'POST' ? panelPost($this, $uri) : panelGet($this, $uri);

        if ($response->status() !== 403 || $response->json('error.code') !== 'FORBIDDEN') {
            $failures[] = "{$name}: {$response->status()} ".($response->json('error.code') ?? '');
        }
    }

    expect($failures)->toBe([]);
})->with(['STAFF', 'MANAGER']);

it('#100: il titolare non riceve FORBIDDEN sulle stesse rotte', function () {
    $fx = bookableTenant();
    $owner = panelUser($fx['tenant']);
    actingAsPanelUser($this, $owner['user'], passwordConfirmed: true);

    panelGet($this, '/api/v1/admin/refunds')->assertOk();
    panelGet($this, '/api/v1/admin/tenant/offboarding')->assertOk();
    panelGet($this, '/api/v1/admin/support-access')->assertOk();
    expect(panelGet($this, '/api/v1/admin/disputes')->json('error.code'))->not->toBe('FORBIDDEN');
});

it('#100: le rotte quotidiane (prenotazioni, calendario) restano aperte a STAFF', function () {
    $fx = bookableTenant();
    $member = panelUser($fx['tenant'], role: 'STAFF');
    actingAsPanelUser($this, $member['user'], passwordConfirmed: true);

    panelGet($this, '/api/v1/admin/reservations')->assertOk();
    panelGet($this, '/api/v1/admin/me')->assertOk()->assertJsonPath('role', 'STAFF');
});
