<?php

use App\Domain\Inventory\DirectBooking\QrMatrix;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Zxing\QrReader;

/*
 * 11.5 — Pagina del gestore (ADR-0023 punto 6): /p/{t} e /e/{t} con le strutture pubblicate, API
 * GET /public/{t} con località, copertina e "prezzo da"; redirect con una sola struttura; 404 per
 * tenant inesistente, non attivo o senza strutture pubblicate; CSP come le pagine esistenti;
 * prenotazioni dirette per la pagina del gestore con QR decodificato uguale al link.
 */

beforeEach(function () {
    $this->withoutVite();
    Carbon::setTestNow('2027-06-01 10:00:00');
    $this->fx = bookableTenant('INSTANT');
    $this->tenant = $this->fx['tenant'];
    $this->slug = $this->fx['slug'];
});
afterEach(fn () => Carbon::setTestNow());

function tenantPageCsp(TestResponse $response): array
{
    $directives = [];

    foreach (explode(';', (string) $response->headers->get('Content-Security-Policy')) as $part) {
        $tokens = preg_split('/\s+/', trim($part)) ?: [];
        $name = array_shift($tokens);

        if ($name) {
            $directives[$name] = $tokens;
        }
    }

    return $directives;
}

/** Seconda struttura pubblicata del tenant, con nome, località, traduzione inglese e unità golden. */
function secondPublishedProperty(string $tenant, string $name, string $city): array
{
    $golden = goldenUnitRows($tenant);
    inTenant($tenant, function () use ($tenant, $golden, $name, $city): void {
        DB::table('properties')->where('id', $golden['property'])->update(['status' => 'PUBLISHED', 'name' => $name, 'city' => $city, 'province' => 'SS', 'timezone' => 'Europe/Rome']);
        DB::table('property_translations')->insert([
            ['id' => uuid7(), 'tenant_id' => $tenant, 'property_id' => $golden['property'], 'locale' => 'it',
                'name' => $name, 'created_at' => now(), 'updated_at' => now()],
            ['id' => uuid7(), 'tenant_id' => $tenant, 'property_id' => $golden['property'], 'locale' => 'en',
                'name' => "{$name} (EN)", 'created_at' => now(), 'updated_at' => now()],
        ]);
    });

    return [...$golden, 'slug' => (string) inTenant($tenant, fn () => DB::table('properties')->where('id', $golden['property'])->value('slug'))];
}

function seasonRow(string $tenant, string $plan, string $range, int $cents): void
{
    inTenant($tenant, fn () => DB::table('season_rules')->insert([
        'id' => uuid7(), 'tenant_id' => $tenant, 'rate_plan_id' => $plan, 'name' => 'Stagione '.$range,
        'date_range' => $range, 'nightly_cents' => $cents, 'priority' => 5, 'created_at' => now(), 'updated_at' => now(),
    ]));
}

it('elenca le strutture pubblicate ordinate per nome, con località, copertina e prezzo da', function () {
    inTenant($this->tenant, fn () => DB::table('properties')->where('id', $this->fx['property'])->update(['name' => 'Villa Mare', 'city' => 'Stintino', 'province' => 'SS']));
    $second = secondPublishedProperty($this->tenant, 'Casa Bianca', 'Alghero');
    $draft = createPropertyRow($this->tenant, 'bozza-nascosta');
    inTenant($this->tenant, fn () => DB::table('unit_photos')->insert([
        'id' => uuid7(), 'tenant_id' => $this->tenant, 'unit_id' => $second['unit'], 'disk' => 'local',
        'path' => 'units/x/0.webp', 'mime_type' => 'image/webp', 'size_bytes' => 10, 'position' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]));

    $response = $this->getJson("/api/v1/public/{$this->slug}?locale=it")->assertOk()
        ->assertJsonPath('slug', $this->slug)
        ->assertJsonPath('locale', 'it')
        ->assertJsonCount(2, 'properties')
        ->assertJsonPath('properties.0.name', 'Casa Bianca')
        ->assertJsonPath('properties.0.slug', $second['slug'])
        ->assertJsonPath('properties.0.locality', ['city' => 'Alghero', 'province' => 'SS'])
        ->assertJsonPath('properties.0.price_from', ['amount_cents' => 12000, 'currency' => 'EUR'])
        ->assertJsonPath('properties.1.name', 'Villa Mare')
        ->assertJsonPath('properties.1.photo', null);

    expect($response->json('properties.0.photo.urls.thumbnail'))->toBeString()
        ->and((string) $response->getContent())->not->toContain('bozza-nascosta')->not->toContain($this->tenant)->not->toContain($draft);

    // In inglese il nome tradotto, e l'ordine segue il nome mostrato.
    $this->getJson("/api/v1/public/{$this->slug}?locale=en")->assertOk()
        ->assertJsonPath('locale', 'en')
        ->assertJsonPath('properties.0.name', 'Casa Bianca (EN)');
});

it('prezzo da: minimo tra prezzo base e stagioni non finite delle unità attive, pulizie escluse', function () {
    $plan = (string) inTenant($this->tenant, fn () => DB::table('rate_plans')->where('unit_id', $this->fx['unit'])->value('id'));
    $second = secondPublishedProperty($this->tenant, 'Casa Bianca', 'Alghero');
    $url = "/api/v1/public/{$this->slug}?locale=it";
    $price = fn (string $name) => collect($this->getJson($url)->assertOk()->json('properties'))->firstWhere('name', $name)['price_from'];

    // Stagioni finite (anche quella che finisce oggi, fine esclusa) non contano.
    seasonRow($this->tenant, $plan, '[2027-01-01,2027-02-01)', 5000);
    seasonRow($this->tenant, $plan, '[2027-05-01,2027-06-01)', 6000);
    expect($price('Casa di prova'))->toBe(['amount_cents' => 12000, 'currency' => 'EUR']);

    // Una stagione futura più economica del prezzo base vale; anche una in corso fino a domani.
    seasonRow($this->tenant, $plan, '[2027-10-01,2027-11-01)', 9000);
    expect($price('Casa di prova')['amount_cents'])->toBe(9000);
    seasonRow($this->tenant, $plan, '[2027-05-20,2027-06-02)', 8500);
    expect($price('Casa di prova')['amount_cents'])->toBe(8500);

    // Unità inattiva più economica: esclusa. Senza alcun piano attivo: null.
    $inactive = createUnitRow($this->tenant, $second['property'], 'Chiusa');
    createRatePlanRow($this->tenant, $inactive, 3000);
    inTenant($this->tenant, fn () => DB::table('units')->where('id', $inactive)->update(['status' => 'INACTIVE']));
    expect($price('Casa Bianca')['amount_cents'])->toBe(12000);

    inTenant($this->tenant, fn () => DB::table('rate_plans')->where('unit_id', $second['unit'])->update(['active' => false]));
    expect($price('Casa Bianca'))->toBeNull();
});

it('con una sola struttura /p/{t} e /e/{t} portano alla struttura conservando lang e da validi', function () {
    $this->get("/p/{$this->slug}?lang=en&da=qr")->assertStatus(302)->assertRedirect("/p/{$this->slug}/{$this->fx['property_slug']}?lang=en&da=qr");
    $this->get("/e/{$this->slug}?da=sito")->assertStatus(302)->assertRedirect("/e/{$this->slug}/{$this->fx['property_slug']}?da=sito");
    // Valori non ammessi scartati, nessun altro parametro inoltrato.
    $this->get("/p/{$this->slug}?lang=de&da=altro&x=1")->assertStatus(302)->assertRedirect("/p/{$this->slug}/{$this->fx['property_slug']}");
});

it('con più strutture serve la SPA: /p/{t} non incorporabile, /e/{t} incorporabile, senza cookie', function () {
    secondPublishedProperty($this->tenant, 'Casa Bianca', 'Alghero');

    $page = $this->get("/p/{$this->slug}")->assertOk()->assertSee('data-embed="0"', escape: false);
    $embed = $this->get("/e/{$this->slug}?lang=en")->assertOk()->assertSee('data-embed="1"', escape: false);

    expect(tenantPageCsp($page)['frame-ancestors'])->toBe(["'none'"])
        ->and(tenantPageCsp($embed)['frame-ancestors'])->toBe(['*'])
        ->and(tenantPageCsp($embed)['script-src'])->not->toContain("'unsafe-inline'")
        ->and($page->headers->getCookies())->toBe([])
        ->and($embed->headers->getCookies())->toBe([]);
});

it('404 per tenant inesistente, non attivo o senza strutture pubblicate', function (string $case) {
    $slug = $this->slug;

    match ($case) {
        'inesistente' => $slug = 'non-esiste',
        'sospeso' => inTenant($this->tenant, fn () => DB::table('tenants')->update(['status' => 'SUSPENDED'])),
        'in-uscita' => inTenant($this->tenant, fn () => DB::table('tenants')->update(['status' => 'OFFBOARDING'])),
        'senza-pubblicate' => inTenant($this->tenant, fn () => DB::table('properties')->update(['status' => 'DRAFT'])),
    };

    $this->getJson("/api/v1/public/{$slug}")->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    $this->get("/p/{$slug}")->assertNotFound();
    $this->get("/e/{$slug}")->assertNotFound();
})->with(['inesistente', 'sospeso', 'in-uscita', 'senza-pubblicate']);

it('il tenant B non vede le strutture del tenant A, e viceversa', function () {
    $other = bookableTenant('INSTANT');
    inTenant($other['tenant'], fn () => DB::table('properties')->update(['name' => 'Casa del tenant B']));

    $mine = (string) $this->getJson("/api/v1/public/{$this->slug}")->assertOk()->getContent();
    $theirs = (string) $this->getJson("/api/v1/public/{$other['slug']}")->assertOk()->getContent();

    expect($mine)->not->toContain('Casa del tenant B')->not->toContain($other['property_slug'])
        ->and($theirs)->toContain('Casa del tenant B')->not->toContain($this->fx['property_slug']);
});

/*
 * Slug fissi, non casuali, come in QrCodeTest (PR #121): con gli slug casuali delle fixture il test del QR
 * falliva ogni tanto (in locale, tenant-bk-eafbb536 in italiano). Su 1000 QR casuali della pagina del
 * gestore, 75 non si decodificavano con le opzioni predefinite di khanamiryan/qrcode-detector-decoder
 * (libreria solo dei test) e nessuno con TRY_HARDER: il difetto è del decodificatore, non del QR.
 * I primi tre casi senza TRY_HARDER non si leggono (tenant-bk-3f7ce1a2 in inglese manda il decodificatore
 * in DivisionByZeroError); base come in CI.
 */
function useFixedTenantSlug(object $test, string $slug): void
{
    config(['app.url' => 'http://127.0.0.1:8000']);
    inTenant($test->tenant, fn () => DB::table('tenants')->where('id', $test->tenant)->update(['slug' => $slug]));
    $test->slug = $slug;
}

function decodeQr(string $png): string
{
    return (string) (new QrReader($png, QrReader::SOURCE_TYPE_BLOB, false))->text(['TRY_HARDER' => true]);
}

it('prenotazioni dirette: link della pagina del gestore, QR decodificato uguale al link e cartoncino con il nome', function (string $slug) {
    useFixedTenantSlug($this, $slug);
    secondPublishedProperty($this->tenant, 'Casa Bianca', 'Alghero');
    inTenant($this->tenant, fn () => DB::table('tenants')->update(['name' => 'Case di Ale']));
    $base = 'http://127.0.0.1:8000';
    signedInOwner($this, $this->tenant);

    panelGet($this, '/api/v1/admin/direct-booking/tenant')->assertOk()
        ->assertJsonPath('data.tenant_name', 'Case di Ale')
        ->assertJsonPath('data.published_count', 2)
        ->assertJsonPath('data.links.it.plain', "{$base}/p/{$this->slug}?lang=it")
        ->assertJsonPath('data.links.en.whatsapp', "{$base}/p/{$this->slug}?lang=en&da=whatsapp")
        ->assertJsonPath('data.embed.it', "{$base}/e/{$this->slug}?lang=it&da=sito");

    foreach (['it', 'en'] as $locale) {
        $png = panelGet($this, "/api/v1/admin/direct-booking/tenant/qr.png?locale={$locale}")->assertOk()->assertHeader('Content-Type', 'image/png');
        expect(decodeQr($png->getContent()))->toBe("{$base}/p/{$this->slug}?lang={$locale}&da=qr");
    }

    $svg = (string) panelGet($this, '/api/v1/admin/direct-booking/tenant/qr.svg?locale=it')->assertOk()->getContent();
    expect($svg)->toStartWith('<?xml')->toContain('<path')
        ->and(QrMatrix::for("{$base}/p/{$this->slug}?lang=it&da=qr")->size())->toBeGreaterThan(20);

    $pdf = (string) panelGet($this, '/api/v1/admin/direct-booking/tenant/card.pdf?locale=en')->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
    expect($pdf)->toStartWith('%PDF-')->toContain('Case di Ale');

    panelGet($this, '/api/v1/admin/direct-booking/tenant/card.pdf?locale=de')->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_FAILED');
})->with([
    'caso difficile, it' => ['tenant-bk-eafbb536'],
    'caso difficile, it ed en' => ['tenant-bk-10b1f52c'],
    'caso difficile, en' => ['tenant-bk-3f7ce1a2'],
    'caso comune' => ['tenant-bk-0f1e2d3c'],
]);

it('prenotazioni dirette del gestore: il proprietario di A ottiene solo i link di A', function () {
    useFixedTenantSlug($this, 'tenant-bk-0f1e2d3c');
    $other = bookableTenant('INSTANT');
    signedInOwner($this, $this->tenant);

    $body = json_encode(panelGet($this, '/api/v1/admin/direct-booking/tenant')->assertOk()->json(), JSON_UNESCAPED_SLASHES);
    $png = panelGet($this, '/api/v1/admin/direct-booking/tenant/qr.png?locale=it')->assertOk()->getContent();

    expect($body)->toContain("/p/{$this->slug}")->not->toContain($other['slug'])
        ->and(decodeQr($png))->toBe("http://127.0.0.1:8000/p/{$this->slug}?lang=it&da=qr");
});
