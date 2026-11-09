<?php

namespace App\Domain\Inventory\DirectBooking;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Matrice di un QR code (10.5, ADR-0022), calcolata con l'encoder di bacon/bacon-qr-code. PNG, SVG e
 * PDF si disegnano da qui con QrRenderer e DirectBookingCard, così i tre formati hanno gli stessi moduli.
 * Correzione d'errore M (15%): buon compromesso tra densità e lettura di un cartoncino stampato.
 */
final class QrMatrix
{
    /** Margine bianco attorno al codice, in moduli (lo standard ne chiede almeno 4). */
    public const QUIET_ZONE = 4;

    /** @param list<list<bool>> $rows true = modulo scuro */
    private function __construct(public readonly string $content, private readonly array $rows) {}

    public static function for(string $content): self
    {
        // Senza prefisso ECI: alcuni lettori lo mostrerebbero nel testo; i link sono solo ASCII.
        $matrix = Encoder::encode($content, ErrorCorrectionLevel::M(), Encoder::DEFAULT_BYTE_MODE_ENCODING, null, false)->getMatrix();
        $rows = [];

        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            $row = [];

            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                $row[] = $matrix->get($x, $y) === 1;
            }
            $rows[] = $row;
        }

        return new self($content, $rows);
    }

    /** Moduli per lato, senza margine. */
    public function size(): int
    {
        return count($this->rows);
    }

    public function isDark(int $x, int $y): bool
    {
        return $this->rows[$y][$x] ?? false;
    }

    /** @return list<list<bool>> */
    public function rows(): array
    {
        return $this->rows;
    }

    /**
     * Tratti orizzontali di moduli scuri consecutivi, per disegnare meno rettangoli.
     *
     * @return list<array{x: int, y: int, length: int}>
     */
    public function runs(): array
    {
        $runs = [];

        foreach ($this->rows as $y => $row) {
            $start = null;

            foreach ([...$row, false] as $x => $dark) {
                if ($dark && $start === null) {
                    $start = $x;
                } elseif (! $dark && $start !== null) {
                    $runs[] = ['x' => $start, 'y' => $y, 'length' => $x - $start];
                    $start = null;
                }
            }
        }

        return $runs;
    }
}
