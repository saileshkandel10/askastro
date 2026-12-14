<?php

namespace App\Modules\Astrology\Services;

/**
 * Minimal dependency-free PDF writer (PDF 1.4, Helvetica core font,
 * vector rectangles/lines/text). Used for kundli/matchmaking reports so
 * no new package is required.
 *
 * Limitation (documented): core PDF fonts have no Devanagari glyphs, so
 * Nepali/Hindi report text is transliterated to Latin by the caller;
 * full Devanagari PDF needs an embedded TTF (future work).
 */
class PdfWriter
{
    /** @var list<list<string>> content-stream ops per page */
    private array $pages = [];

    private int $current = -1;

    public const PAGE_W = 595.28; // A4

    public const PAGE_H = 841.89;

    public function addPage(): void
    {
        $this->pages[] = [];
        $this->current++;
    }

    private function op(string $op): void
    {
        if ($this->current < 0) {
            $this->addPage();
        }
        $this->pages[$this->current][] = $op;
    }

    /** Filled rectangle; $y measured from top. Color as [r,g,b] 0–1. */
    public function rect(float $x, float $y, float $w, float $h, array $color): void
    {
        $this->op(sprintf('%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f', $color[0], $color[1], $color[2], $x, self::PAGE_H - $y - $h, $w, $h));
    }

    public function line(float $x1, float $y1, float $x2, float $y2, array $color = [0.2, 0.2, 0.2], float $width = 0.7): void
    {
        $this->op(sprintf(
            '%.3f %.3f %.3f RG %.2f w %.2f %.2f m %.2f %.2f l S',
            $color[0], $color[1], $color[2], $width, $x1, self::PAGE_H - $y1, $x2, self::PAGE_H - $y2
        ));
    }

    /** Text at ($x, $y-from-top baseline). $font: regular|bold|italic. */
    public function text(float $x, float $y, string $text, float $size = 10, string $font = 'regular', array $color = [0.1, 0.1, 0.15]): void
    {
        $fontName = match ($font) {
            'bold' => 'F2',
            'italic' => 'F3',
            default => 'F1',
        };
        $this->op(sprintf(
            'BT /%s %.1f Tf %.3f %.3f %.3f rg %.2f %.2f Td (%s) Tj ET',
            $fontName, $size, $color[0], $color[1], $color[2], $x, self::PAGE_H - $y, $this->escape($text)
        ));
    }

    /** Approximate rendered width of Helvetica text. */
    public static function textWidth(string $text, float $size): float
    {
        return strlen($text) * $size * 0.52;
    }

    public function centeredText(float $centerX, float $y, string $text, float $size = 10, string $font = 'regular', array $color = [0.1, 0.1, 0.15]): void
    {
        $this->text($centerX - self::textWidth($text, $size) / 2, $y, $text, $size, $font, $color);
    }

    private function escape(string $text): string
    {
        // Core fonts are Latin-1; drop anything outside it (caller
        // transliterates Devanagari) and escape PDF string delimiters.
        $text = mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');
        $text = preg_replace('/[^\x20-\x7E\xA0-\xFF]/', '', $text) ?? '';

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    public function output(): string
    {
        if ($this->pages === []) {
            $this->addPage();
        }
        $objects = [];
        $pageObjectIds = [];
        $nextId = 1;
        $catalogId = $nextId++;
        $pagesId = $nextId++;
        $fontIds = [$nextId++, $nextId++, $nextId++];
        $contentIds = [];
        foreach ($this->pages as $i => $ops) {
            $contentIds[$i] = $nextId++;
            $pageObjectIds[$i] = $nextId++;
        }

        $objects[$catalogId] = "<< /Type /Catalog /Pages {$pagesId} 0 R >>";
        $kids = implode(' ', array_map(fn ($id) => "{$id} 0 R", $pageObjectIds));
        $objects[$pagesId] = "<< /Type /Pages /Kids [{$kids}] /Count ".count($this->pages).' >>';
        $fonts = ['Helvetica', 'Helvetica-Bold', 'Helvetica-Oblique'];
        foreach ($fontIds as $i => $id) {
            $objects[$id] = "<< /Type /Font /Subtype /Type1 /BaseFont /{$fonts[$i]} /Encoding /WinAnsiEncoding >>";
        }
        foreach ($this->pages as $i => $ops) {
            $stream = implode("\n", $ops);
            $objects[$contentIds[$i]] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
            $objects[$pageObjectIds[$i]] = sprintf(
                '<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2f %.2f] /Contents %d 0 R /Resources << /Font << /F1 %d 0 R /F2 %d 0 R /F3 %d 0 R >> >> >>',
                $pagesId, self::PAGE_W, self::PAGE_H, $contentIds[$i], $fontIds[0], $fontIds[1], $fontIds[2]
            );
        }

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        ksort($objects);
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root {$catalogId} 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
    }
}
