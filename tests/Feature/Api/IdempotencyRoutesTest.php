<?php

use App\Domain\Inventory\Models\InventoryConflict;
use App\Domain\Payments\Gateway\Fake\FakeOperation;
use App\Domain\Reservations\Enums\ReservationStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
 * Verifica pre-pilota (8e, I9, 07 "Convenzioni"): tutte le POST che creano prenotazioni, checkout,
 * preventivi, rimborsi o cambiano stato richiedono Idempotency-Key. Il middleware è provato in
 * IdempotencyKeyTest su rotte finte; qui (1) il catalogo delle rotte reali e (2) stessa chiave e stesso
 * corpo → stessa risposta senza secondo effetto, corpo diverso → 422 IDEMPOTENCY_KEY_REUSED su rotte vere.
 */

/** POST admin che non cambiano stato: anteprime di calcolo. */
const NON_MUTATING_ADMIN_POSTS = [
    'admin.units.price-preview',
    'admin.reservations.modify-preview',
];

/** @return list<RoutingRoute> */
function adminStatePosts(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $r): bool => in_array('POST', $r->methods(), true)
            && str_starts_with($r->uri(), 'api/v1/admin/')
            && ! str_starts_with($r->uri(), 'api/v1/admin/auth/'))
        ->reject(fn (RoutingRoute $r): bool => in_array($r->getName(), [...NON_MUTATING_ADMIN_POSTS], true))
        ->values()->all();
}

it('ogni POST admin che cambia stato ha il middleware idempotent prima del contesto tenant', function () {
    $routes = adminStatePosts();
    expect(count($routes))->toBeGreaterThanOrEqual(34);

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();
        $idempotent = array_search('idempotent', $middleware, true);
        $tenant = collect($middleware)->search(fn (string $m): bool => $m === 'tenant' || str_starts_with($m, 'tenant:'));

        expect($idempotent)->not->toBeFalse("{$route->getName()} senza Idempotency-Key");

        // L'area della piattaforma (ADR-0023) non apre il contesto di un tenant.
        if ($tenant !== false) {
            expect($idempotent)->toBeLessThan($tenant, "{$route->getName()}: idempotent dopo tenant");
        }
    }
});

it('le POST pubbliche che creano prenotazioni o accettano preventivi sono idempotenti', function () {
    foreach (['public.reservations.store', 'public.quotes.accept'] as $name) {
        $route = Route::getRoutes()->getByName($name);
        expect($route)->not->toBeNull($name)
            ->and($route->gatherMiddleware())->toContain('idempotent');
    }
});

it('rotta reale (conflitto ignorato): stessa chiave e stesso corpo → stessa risposta, un solo cambio di stato', function () {
    $fx = bookableTenant('REQUEST'); // I12: calendari esterni solo su unità REQUEST
    signedInOwner($this, $fx['tenant']);
    $conflictId = createConflictRow($fx['tenant'], $fx['unit'], '[2027-07-10,2027-07-14)');
    $key = uuid7();
    $body = ['notes' => 'Già gestito al telefono'];

    $first = panelPost($this, "/api/v1/admin/conflicts/{$conflictId}/ignore", $body, $key)->assertOk();
    $audit = inTenant($fx['tenant'], fn () => DB::table('audit_log')->where('subject_id', $conflictId)->count());

    $again = panelPost($this, "/api/v1/admin/conflicts/{$conflictId}/ignore", $body, $key)->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($again->json())->toBe($first->json())
        ->and(inTenant($fx['tenant'], fn () => InventoryConflict::query()->findOrFail($conflictId)->status->value))->toBe('IGNORED')
        ->and(inTenant($fx['tenant'], fn () => DB::table('audit_log')->where('subject_id', $conflictId)->count()))->toBe($audit);

    // Stessa chiave, corpo diverso → 422, nessun effetto.
    panelPost($this, "/api/v1/admin/conflicts/{$conflictId}/ignore", ['notes' => 'Altro'], $key)
        ->assertStatus(422)->assertJsonPath('error.code', 'IDEMPOTENCY_KEY_REUSED');

    // Senza chiave → 400 prima di qualsiasi scrittura.
    $this->flushHeaders()->withHeader('Referer', TEST_PANEL_ORIGIN.'/app')->postJson("/api/v1/admin/conflicts/{$conflictId}/investigate")
        ->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_FAILED');
});

it('rotta reale (approvazione): la ripetizione con la stessa chiave non approva due volte', function () {
    $fx = bookableTenant('REQUEST');
    signedInOwner($this, $fx['tenant']);
    $reservation = reservationIn($fx, ReservationStatus::AWAITING_APPROVAL);
    $key = uuid7();

    $first = panelPost($this, "/api/v1/admin/reservations/{$reservation->id}/approve", [], $key)->assertOk();
    $again = panelPost($this, "/api/v1/admin/reservations/{$reservation->id}/approve", [], $key)->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($again->json())->toBe($first->json())
        ->and(fakeGateway()->calls(FakeOperation::CAPTURE))->toHaveCount(1);

    panelPost($this, "/api/v1/admin/reservations/{$reservation->id}/approve", ['note' => 'diverso'], $key)
        ->assertStatus(422)->assertJsonPath('error.code', 'IDEMPOTENCY_KEY_REUSED');
});

it('#99: le POST che creano risorse (strutture, unità, stagioni, feed, export…) richiedono la chiave; PATCH e DELETE no', function () {
    foreach (['admin.properties.store', 'admin.units.store', 'admin.units.photos.store', 'admin.units.seasons.store', 'admin.units.ics-feeds.store',
        'admin.units.external-calendars.store', 'admin.external-calendars.sync-now', 'admin.units.calendar-checklist.confirm',
        'admin.stripe.onboarding-link', 'admin.tenant.export'] as $name) {
        expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain('idempotent');
    }

    $nonPost = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $r): bool => str_starts_with($r->uri(), 'api/v1/admin/') && array_intersect(['PUT', 'PATCH', 'DELETE'], $r->methods()) !== [])
        ->filter(fn (RoutingRoute $r): bool => in_array('idempotent', $r->gatherMiddleware(), true))
        ->map(fn (RoutingRoute $r): string => (string) $r->getName())->values()->all();
    expect($nonPost)->toBe([]);
});

it('#99: creazione di una struttura senza chiave → 400; con la stessa chiave → una sola struttura', function () {
    $fx = bookableTenant('INSTANT');
    signedInOwner($this, $fx['tenant']);
    $body = ['name' => 'Seconda struttura', 'slug' => 'seconda-struttura', 'timezone' => 'Europe/Rome', 'country_code' => 'IT'];

    $this->withHeader('Referer', TEST_PANEL_ORIGIN.'/app')->postJson('/api/v1/admin/properties', $body)
        ->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_FAILED');

    $key = uuid7();
    $first = panelPost($this, '/api/v1/admin/properties', $body, $key);
    $count = inTenant($fx['tenant'], fn () => DB::table('properties')->count());
    $again = panelPost($this, '/api/v1/admin/properties', $body, $key)->assertHeader('Idempotent-Replayed', 'true');

    expect($again->getStatusCode())->toBe($first->getStatusCode())
        ->and(inTenant($fx['tenant'], fn () => DB::table('properties')->count()))->toBe($count);
});

it('#99: foto con la stessa chiave ma file diverso → 422 IDEMPOTENCY_KEY_REUSED', function () {
    $fx = bookableTenant('INSTANT');
    signedInOwner($this, $fx['tenant']);
    $key = uuid7();
    $post = fn (string $content) => $this->withHeaders(['Referer' => TEST_PANEL_ORIGIN.'/app', 'Idempotency-Key' => $key, 'Accept' => 'application/json'])
        ->post("/api/v1/admin/units/{$fx['unit']}/photos", ['photo' => UploadedFile::fake()->createWithContent('a.txt', $content)]);

    // Il primo invio passa il controllo della chiave (l'esito della validazione del file non conta qui).
    $first = $post('primo contenuto');
    expect($first->json('error.details.fields'))->not->toHaveKey('Idempotency-Key');

    $post('secondo contenuto')->assertStatus(422)->assertJsonPath('error.code', 'IDEMPOTENCY_KEY_REUSED');
});
