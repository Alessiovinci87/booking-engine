<?php

use App\Domain\Inventory\DirectBooking\DirectBookingCard;
use App\Domain\Inventory\DirectBooking\QrMatrix;
use App\Domain\Inventory\DirectBooking\SimplePdf;
use App\Domain\Inventory\Models\Property;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Zxing\QrReader;

/*
 * 10.5 (ADR-0022): QR del link della struttura con provenienza `qr`, in PNG e SVG, e cartoncino A6 in
 * PDF, nelle due lingue. Il PNG si decodifica (libreria di sviluppo khanamiryan/qrcode-detector-decoder)
 * e deve dare esattamente il link; SVG e PDF devono avere gli stessi moduli della matrice.
 */

beforeEach(function () {
    Carbon::setTestNow('2027-06-01 10:00:00');
    $this->fx = bookableTenant('INSTANT');
    $this->base = "/api/v1/admin/properties/{$this->fx['property']}/direct-booking";
    $this->link = fn (string $locale) => rtrim((string) config('app.url'), '/')."/p/{$this->fx['slug']}/{$this->fx['property_slug']}?lang={$locale}&da=qr";
    signedInOwner($this, $this->fx['tenant']);
});
afterEach(fn () => Carbon::setTestNow());

/** Matrice ricostruita dai tratti del path SVG (M x y h n v1 h-n z), margine tolto. */
function matrixFromSvg(string $svg, int $size): array
{
    $rows = array_fill(0, $size, array_fill(0, $size, false));
    preg_match('/<path[^>]* d="([^"]*)"/', $svg, $path);
    preg_match_all('/M(\d+) (\d+)h(\d+)v1h-\d+z/', $path[1] ?? '', $runs, PREG_SET_ORDER);

    foreach ($runs as [, $x, $y, $length]) {
        for ($i = 0; $i < (int) $length; $i++) {
            $rows[(int) $y - QrMatrix::QUIET_ZONE][(int) $x - QrMatrix::QUIET_ZONE + $i] = true;
        }
    }

    return $rows;
}

/** Matrice ricostruita dai rettangoli neri ("0 g … re f") del PDF del cartoncino. */
function matrixFromPdf(string $pdf, int $size): array
{
    $module = DirectBookingCard::QR_SIDE / ($size + 2 * QrMatrix::QUIET_ZONE);
    preg_match_all('/^0 g ([\d.]+) ([\d.]+) ([\d.]+) ([\d.]+) re f$/m', $pdf, $rects, PREG_SET_ORDER);
    $left = min(array_map(fn ($r) => (float) $r[1], $rects));
    $top = max(array_map(fn ($r) => (float) $r[2] + (float) $r[4], $rects));
    $rows = array_fill(0, $size, array_fill(0, $size, false));

    foreach ($rects as [, $x, $y, $width, $height]) {
        $column = (int) round(((float) $x - $left) / $module);
        $row = (int) round(($top - (float) $y - (float) $height) / $module);

        for ($i = 0; $i < (int) round((float) $width / $module); $i++) {
            $rows[$row][$column + $i] = true;
        }
    }

    return $rows;
}

/*
 * Link fissi, non casuali: con gli slug casuali delle fixture il test falliva circa una volta su 27.
 * Analisi (verifica della PR #120): su 300 QR casuali 11 non si decodificavano con le opzioni
 * predefinite di khanamiryan/qrcode-detector-decoder, ma erano tutti validi (letti esattamente da un
 * secondo decodificatore indipendente, zxing-cpp, livello M). Con TRY_HARDER la stessa libreria li legge
 * tutti, e anche 1000 nuovi QR casuali, senza errori. Il difetto era del decodificatore, non del QR.
 * I primi due casi sono tra quelli che senza TRY_HARDER non si leggevano; base come in CI.
 */
it('il QR in PNG si decodifica esattamente nel link con provenienza qr, nelle due lingue', function (string $locale, string $tenantSlug, string $propertySlug) {
    config(['app.url' => 'http://127.0.0.1:8000']);
    inTenant($this->fx['tenant'], function () use ($tenantSlug, $propertySlug): void {
        DB::table('tenants')->where('id', $this->fx['tenant'])->update(['slug' => $tenantSlug]);
        DB::table('properties')->where('id', $this->fx['property'])->update(['slug' => $propertySlug]);
    });
    $link = "http://127.0.0.1:8000/p/{$tenantSlug}/{$propertySlug}?lang={$locale}&da=qr";

    $response = panelGet($this, "{$this->base}/qr.png?locale={$locale}")->assertOk()->assertHeader('Content-Type', 'image/png');

    expect($response->headers->get('Content-Disposition'))->toContain('attachment; filename="')->toContain('.png"')
        ->and(QrMatrix::for($link)->content)->toBe($link)
        ->and((new QrReader($response->getContent(), QrReader::SOURCE_TYPE_BLOB, false))->text(['TRY_HARDER' => true]))->toBe($link);
})->with([
    'caso difficile, en' => ['en', 'tenant-bk-e78a9250', 'casa-golden-64c515'],
    'caso difficile, it' => ['it', 'tenant-bk-384343b2', 'casa-golden-3f3ef7'],
    'caso comune, it' => ['it', 'tenant-bk-0f1e2d3c', 'casa-golden-4b5a69'],
    'caso comune, en' => ['en', 'tenant-bk-7c8d9e0f', 'casa-golden-a1b2c3'],
]);

it('il QR in SVG ha gli stessi moduli della matrice del link', function () {
    $response = panelGet($this, "{$this->base}/qr.svg?locale=en")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    $matrix = QrMatrix::for(($this->link)('en'));
    $svg = (string) $response->getContent();

    expect($svg)->toStartWith('<?xml')->not->toContain('<script')
        ->and(matrixFromSvg($svg, $matrix->size()))->toBe($matrix->rows());
});

it('il cartoncino è un PDF A6 con nome, testi nella lingua scelta e lo stesso QR', function (string $locale, string $headline, string $benefits) {
    $response = panelGet($this, "{$this->base}/card.pdf?locale={$locale}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $pdf = (string) $response->getContent();
    $matrix = QrMatrix::for(($this->link)($locale));
    $name = inTenant($this->fx['tenant'], fn () => Property::query()->findOrFail($this->fx['property'])->name);

    expect($pdf)->toStartWith('%PDF-1.4')->toEndWith("%%EOF\n")
        ->and($pdf)->toContain('/MediaBox [0 0 297.64 419.53]')
        ->and($pdf)->toContain('('.SimplePdf::winAnsi($name).') Tj')
        ->and($pdf)->toContain(SimplePdf::winAnsi($benefits))
        ->and(matrixFromPdf($pdf, $matrix->size()))->toBe($matrix->rows())
        ->and($pdf)->not->toContain('@');

    // Il titolo intero sta su una o due righe: le sue parole compaiono tutte, in ordine.
    preg_match_all('/\(([^)]*)\) Tj/', $pdf, $texts);
    expect(implode(' ', $texts[1]))->toContain(SimplePdf::winAnsi($headline));
})->with([
    'italiano' => ['it', 'La prossima volta prenota direttamente:', 'miglior prezzo, nessuna commissione'],
    'inglese' => ['en', 'Next time, book direct:', 'best price, no fees'],
]);

it('xref del PDF coerente: ogni oggetto all\'offset dichiarato', function () {
    $pdf = (string) panelGet($this, "{$this->base}/card.pdf")->assertOk()->getContent();
    preg_match('/startxref\n(\d+)\n/', $pdf, $start);
    preg_match_all('/^(\d{10}) 00000 n $/m', substr($pdf, (int) $start[1]), $offsets);

    foreach ($offsets[1] as $index => $offset) {
        expect(substr($pdf, (int) $offset, strlen(($index + 1).' 0 obj')))->toBe(($index + 1).' 0 obj');
    }
    expect($offsets[1])->toHaveCount(7);
});

it('lingua fuori elenco: 400; struttura di un altro tenant: 404; senza sessione: 401', function () {
    panelGet($this, "{$this->base}/qr.png?locale=de")->assertStatus(400)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    panelGet($this, "{$this->base}/qr.gif")->assertNotFound();

    $other = bookableTenant('INSTANT');
    panelGet($this, "/api/v1/admin/properties/{$other['property']}/direct-booking/card.pdf")->assertNotFound();
    panelGet($this, "/api/v1/admin/properties/{$other['property']}/direct-booking/qr.svg")->assertNotFound();

    auth()->forgetGuards();
    $this->flushSession();
    $this->getJson("{$this->base}/qr.png", ['Referer' => TEST_PANEL_ORIGIN.'/app'])->assertUnauthorized();
});
