<?php

namespace App\Domain\Inventory\DirectBooking;

use RuntimeException;

/**
 * PNG (GD) e SVG di un QR code dalla stessa matrice (10.5, ADR-0022). Nero su bianco, con il margine
 * standard di 4 moduli: è quello che leggono meglio le fotocamere dei telefoni.
 */
final class QrRenderer
{
    public function png(QrMatrix $matrix, int $moduleSize = 12): string
    {
        $moduleSize = max(1, $moduleSize);
        $side = max(1, ($matrix->size() + 2 * QrMatrix::QUIET_ZONE) * $moduleSize);
        $image = imagecreate($side, $side) ?: throw new RuntimeException('GD: immagine non creata');
        imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);

        if ($black === false) {
            throw new RuntimeException('GD: colore non allocato');
        }

        foreach ($matrix->runs() as $run) {
            $x = ($run['x'] + QrMatrix::QUIET_ZONE) * $moduleSize;
            $y = ($run['y'] + QrMatrix::QUIET_ZONE) * $moduleSize;
            imagefilledrectangle($image, $x, $y, $x + $run['length'] * $moduleSize - 1, $y + $moduleSize - 1, $black);
        }

        ob_start();
        imagepng($image, null, 9);

        return (string) ob_get_clean();
    }

    public function svg(QrMatrix $matrix): string
    {
        $side = $matrix->size() + 2 * QrMatrix::QUIET_ZONE;
        $path = '';

        foreach ($matrix->runs() as $run) {
            $path .= sprintf('M%d %dh%dv1h-%dz', $run['x'] + QrMatrix::QUIET_ZONE, $run['y'] + QrMatrix::QUIET_ZONE, $run['length'], $run['length']);
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" width="%2$d" height="%2$d" shape-rendering="crispEdges">', $side, $side * 10)
            .sprintf('<rect width="%1$d" height="%1$d" fill="#ffffff"/>', $side)
            .'<path fill="#000000" d="'.$path.'"/>'
            ."</svg>\n";
    }
}
