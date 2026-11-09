<?php

namespace App\Domain\Inventory\DirectBooking;

/**
 * Scrittore PDF minimo per una pagina fissa (10.5, ADR-0022): testo in Helvetica e Helvetica-Bold (font
 * standard del PDF, nessun font incorporato, codifica WinAnsi per le lettere accentate italiane) e
 * rettangoli pieni. Basta per il cartoncino del QR senza aggiungere librerie in produzione.
 * Coordinate in punti tipografici (1/72 di pollice), origine in basso a sinistra.
 */
final class SimplePdf
{
    /** Larghezze Helvetica dei caratteri 32–126, in millesimi di em (metriche standard Adobe). */
    private const HELVETICA = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    private const HELVETICA_BOLD = [
        278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584,
    ];

    /** @var list<string> */
    private array $operations = [];

    public function __construct(public readonly float $width, public readonly float $height, private readonly string $title = '') {}

    /** Larghezza di un testo in punti (lettere accentate come una lettera media). */
    public static function textWidth(string $text, float $size, bool $bold = false): float
    {
        $widths = $bold ? self::HELVETICA_BOLD : self::HELVETICA;
        $total = 0;

        foreach (str_split(self::winAnsi($text)) as $char) {
            $code = ord($char);
            $total += $widths[$code - 32] ?? 556;
        }

        return $total * $size / 1000;
    }

    /**
     * Divide un testo in righe che stanno in una larghezza.
     *
     * @return list<string>
     */
    public static function wrap(string $text, float $size, float $maxWidth, bool $bold = false): array
    {
        $lines = [];
        $line = '';

        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $candidate = $line === '' ? $word : "{$line} {$word}";

            if ($line !== '' && self::textWidth($candidate, $size, $bold) > $maxWidth) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }

        return $line === '' ? $lines : [...$lines, $line];
    }

    public function text(float $x, float $y, string $text, float $size, bool $bold = false, float $gray = 0.0): void
    {
        $this->operations[] = sprintf('BT %s g /%s %s Tf %s %s Td (%s) Tj ET', self::n($gray), $bold ? 'F2' : 'F1', self::n($size), self::n($x), self::n($y), self::escape(self::winAnsi($text)));
    }

    public function centeredText(float $y, string $text, float $size, bool $bold = false, float $gray = 0.0): void
    {
        $this->text(($this->width - self::textWidth($text, $size, $bold)) / 2, $y, $text, $size, $bold, $gray);
    }

    public function rectangle(float $x, float $y, float $width, float $height, float $gray = 0.0): void
    {
        $this->operations[] = sprintf('%s g %s %s %s %s re f', self::n($gray), self::n($x), self::n($y), self::n($width), self::n($height));
    }

    /** Bordo di un rettangolo (linea sottile), per il segno di taglio del cartoncino. */
    public function strokeRectangle(float $x, float $y, float $width, float $height, float $gray = 0.8): void
    {
        $this->operations[] = sprintf('%s G 0.5 w %s %s %s %s re S', self::n($gray), self::n($x), self::n($y), self::n($width), self::n($height));
    }

    public function output(): string
    {
        $content = implode("\n", $this->operations);
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>', self::n($this->width), self::n($this->height)),
            sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($content) + 1, $content),
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            sprintf('<< /Title (%s) /Producer (Booking Engine) >>', self::escape(self::winAnsi($this->title))),
        ];

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n".'0 '.(count($objects) + 1)."\n"."0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.sprintf("trailer\n<< /Size %d /Root 1 0 R /Info 7 0 R >>\nstartxref\n%d\n%%%%EOF\n", count($objects) + 1, $xref);
    }

    /** UTF-8 → Windows-1252 (WinAnsi); i caratteri senza equivalente diventano "?". */
    public static function winAnsi(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);

        return $converted === false ? (string) preg_replace('/[^\x20-\x7E]/', '?', $text) : $converted;
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
    }

    private static function n(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
