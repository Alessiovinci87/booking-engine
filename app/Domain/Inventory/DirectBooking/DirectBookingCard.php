<?php

namespace App\Domain\Inventory\DirectBooking;

use App\Domain\Inventory\Models\Property;
use App\Domain\Tenancy\Enums\Locale;

/**
 * Cartoncino A6 da stampare e lasciare in casa (10.5, ADR-0022): nome della struttura, invito a
 * prenotare direttamente, QR del link con provenienza `qr` e indirizzo. Per la pagina del gestore
 * (11.5, ADR-0023) porta il nome dell'attività e nessun indirizzo. Testi dalle traduzioni
 * (`direct_booking.card`), nessun dato degli ospiti.
 */
final class DirectBookingCard
{
    /** A6 = 105 × 148 mm in punti tipografici. */
    public const WIDTH = 297.64;

    public const HEIGHT = 419.53;

    private const MARGIN = 24.0;

    /** Lato del QR stampato, margine bianco compreso: circa 6,2 cm. */
    public const QR_SIDE = 175.0;

    /** Sovrapposizione dei moduli (punti): evita le sottili righe bianche tra rettangoli vicini. */
    private const BLEED = 0.3;

    public function pdf(Property $property, QrMatrix $qr, Locale $locale): string
    {
        $address = array_values(array_filter([
            trim(implode(' ', array_filter([$property->address_line1, $property->address_line2]))),
            trim(implode(' ', array_filter([$property->postal_code, $property->city, $property->province ? "({$property->province})" : null]))),
        ]));

        return $this->render($property->name, $address, $qr, $locale);
    }

    /** Cartoncino della pagina del gestore: nome dell'attività, senza indirizzo. */
    public function tenantPdf(string $tenantName, QrMatrix $qr, Locale $locale): string
    {
        return $this->render($tenantName, [], $qr, $locale);
    }

    /** @param  list<string>  $address */
    private function render(string $name, array $address, QrMatrix $qr, Locale $locale): string
    {
        $t = fn (string $key, array $replace = []): string => (string) __("direct_booking.card.{$key}", $replace, $locale->value);
        $pdf = new SimplePdf(self::WIDTH, self::HEIGHT, $t('title', ['name' => $name]));
        $inner = self::WIDTH - 2 * self::MARGIN;

        // Nome della struttura: grassetto, rimpicciolito finché sta su una riga.
        $size = 20.0;

        while ($size > 11 && SimplePdf::textWidth($name, $size, true) > $inner) {
            $size -= 0.5;
        }
        $y = self::HEIGHT - self::MARGIN - $size;

        foreach (SimplePdf::wrap($name, $size, $inner, true) as $line) {
            $pdf->centeredText($y, $line, $size, true);
            $y -= $size * 1.2;
        }
        $pdf->rectangle(self::WIDTH / 2 - 20, $y + 4, 40, 1.5, 0.35);
        $y -= 18;

        foreach (SimplePdf::wrap($t('headline'), 14, $inner, true) as $line) {
            $pdf->centeredText($y, $line, 14, true);
            $y -= 17;
        }

        foreach (SimplePdf::wrap($t('benefits'), 12, $inner) as $line) {
            $pdf->centeredText($y, $line, 12, false, 0.2);
            $y -= 15;
        }

        // QR centrato sotto i testi, margine bianco di 4 moduli compreso nel lato.
        $modules = $qr->size() + 2 * QrMatrix::QUIET_ZONE;
        $module = self::QR_SIDE / $modules;
        $left = (self::WIDTH - self::QR_SIDE) / 2;
        $top = $y - 6;

        foreach ($qr->runs() as $run) {
            $pdf->rectangle(
                $left + ($run['x'] + QrMatrix::QUIET_ZONE) * $module,
                $top - ($run['y'] + QrMatrix::QUIET_ZONE + 1) * $module - self::BLEED,
                $run['length'] * $module + self::BLEED,
                $module + self::BLEED,
            );
        }
        $y = $top - self::QR_SIDE - 6;

        foreach (SimplePdf::wrap($t('scan'), 9, $inner) as $line) {
            $pdf->centeredText($y, $line, 9, false, 0.3);
            $y -= 11;
        }

        $y = self::MARGIN + 11 * (count($address) - 1);

        foreach ($address as $line) {
            $pdf->centeredText($y, $line, 8.5, false, 0.35);
            $y -= 11;
        }

        return $pdf->output();
    }
}
