<?php

use App\Domain\Tenancy\Enums\MemberRole;
use App\Domain\Tenancy\TenantProvisioning;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * Verifica pre-pilota (8c): permessi per ruolo. 08: "OWNER attivo nella 1.0; MANAGER e STAFF
 * definiti nelle policy ma non assegnabili da UI". Le policy non esistono (issue #100): qui si verifica
 * che il rischio resti contenuto (solo OWNER creati, nessuna rotta per aggiungere membri o cambiare
 * ruolo) e, come atteso-fallito, il minimo di qualsiasi matrice per MANAGER e STAFF.
 */

it('il provisioning crea solo il titolare (OWNER)', function () {
    $result = app(TenantProvisioning::class)->create('prova-ruoli-'.substr(uuid7(), -6), 'Prova ruoli', 'titolare.ruoli@example.test', 'Una-password-lunga-e-sicura-2026');

    $roles = inTenant($result['tenant']->id, fn () => DB::table('tenant_members')->pluck('role')->all());
    expect($roles)->toBe([MemberRole::OWNER->value]);
});

it('nessuna rotta permette di aggiungere membri o cambiarne il ruolo', function () {
    $uris = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $r): bool => array_intersect($r->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [])
        ->map(fn (RoutingRoute $r): string => $r->uri());

    expect($uris->filter(fn (string $uri): bool => (bool) preg_match('/member|role|invit|team|users?\b/i', $uri))->values()->all())->toBe([]);
});

it('GET /admin/me restituisce il ruolo del membro', function () {
    signedInOwner($this);
    panelGet($this, '/api/v1/admin/me')->assertOk()->assertJsonPath('role', 'OWNER');
});

it('atteso-fallito #100: le azioni riservate al titolare sono negate a STAFF e MANAGER', function (string $role) {
    $fx = bookableTenant();
    $member = panelUser($fx['tenant'], role: $role);
    actingAsPanelUser($this, $member['user'], passwordConfirmed: true);

    expectedFailure('#100', function () {
        panelPost($this, '/api/v1/admin/tenant/offboarding/start')->assertForbidden();
        panelPost($this, '/api/v1/admin/tenant/export')->assertForbidden();
        panelPost($this, '/api/v1/admin/stripe/onboarding-link')->assertForbidden();
    });
})->with(['STAFF', 'MANAGER']);
