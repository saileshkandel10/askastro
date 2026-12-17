<?php

namespace App\Modules\Courses\Services;

use App\Modules\Astrology\Services\PdfWriter;
use App\Modules\Courses\Models\CourseCertificate;

/**
 * Branded certificate PDF via the dependency-free PdfWriter (navy /
 * royal / gold / ivory). Core PDF fonts are Latin-1, so Devanagari
 * names/titles are transliterated by dropping non-Latin glyphs — the
 * verification page shows the exact stored values (documented limit,
 * same as Phase 5 reports).
 */
class CourseCertificatePdfService
{
    public function pdf(CourseCertificate $certificate): string
    {
        $navy = [0x11 / 255, 0x15 / 255, 0x2C / 255];
        $royal = [0x29 / 255, 0x24 / 255, 0x48 / 255];
        $gold = [0xC4 / 255, 0x9A / 255, 0x52 / 255];
        $ivory = [0xF6 / 255, 0xF1 / 255, 0xE8 / 255];
        $ink = [0.12, 0.12, 0.18];

        $writer = new PdfWriter;
        $writer->addPage();
        $w = PdfWriter::PAGE_W;
        $writer->rect(0, 0, $w, PdfWriter::PAGE_H, $ivory);
        $writer->rect(0, 0, $w, 150, $navy);
        $writer->rect(0, 150, $w, 4, $gold);
        $writer->rect(36, 190, $w - 72, 470, [1, 1, 1]);
        $writer->line(36, 190, $w - 36, 190, $gold, 1.2);
        $writer->line(36, 660, $w - 36, 660, $gold, 1.2);
        $writer->line(36, 190, 36, 660, $gold, 1.2);
        $writer->line($w - 36, 190, $w - 36, 660, $gold, 1.2);

        $writer->centeredText($w / 2, 70, 'ASK ASTRO', 30, 'bold', $ivory);
        $writer->centeredText($w / 2, 100, 'Certificate of Completion', 16, 'regular', $gold);
        $writer->centeredText($w / 2, 126, 'Vedic Astrology Learning', 11, 'italic', $ivory);

        $writer->centeredText($w / 2, 250, 'This is to certify that', 12, 'italic', $ink);
        $writer->centeredText($w / 2, 300, $certificate->student_name, 28, 'bold', $royal);
        $writer->line($w / 2 - 160, 318, $w / 2 + 160, 318, $gold, 1);
        $writer->centeredText($w / 2, 355, 'has successfully completed the course', 12, 'italic', $ink);
        foreach ($this->wrap($certificate->course_title, 42) as $i => $line) {
            $writer->centeredText($w / 2, 400 + $i * 28, $line, 20, 'bold', $navy);
        }
        if ($certificate->instructor_name) {
            $writer->centeredText($w / 2, 500, 'Instructor: '.$certificate->instructor_name, 12, 'regular', $ink);
        }
        $writer->centeredText($w / 2, 535, 'Issued: '.($certificate->issued_at?->format('d M Y') ?? ''), 12, 'regular', $ink);
        $writer->centeredText($w / 2, 590, 'Verification code: '.$certificate->verification_code, 12, 'bold', $royal);
        $writer->centeredText($w / 2, 615, 'Verify at /courses/certificates/verify/'.$certificate->verification_code, 10, 'regular', $ink);

        $writer->rect(0, PdfWriter::PAGE_H - 64, $w, 64, $navy);
        $writer->rect(0, PdfWriter::PAGE_H - 68, $w, 4, $gold);
        $writer->centeredText($w / 2, PdfWriter::PAGE_H - 28, 'ASK ASTRO - askastro - Kathmandu, Nepal', 10, 'regular', $ivory);

        return $writer->output();
    }

    /** @return list<string> */
    private function wrap(string $text, int $maxChars): array
    {
        $lines = [];
        $current = '';
        foreach (preg_split('/\s+/', trim($text)) ?: [] as $word) {
            if ($current !== '' && mb_strlen($current.' '.$word) > $maxChars) {
                $lines[] = $current;
                $current = $word;
            } else {
                $current = $current === '' ? $word : $current.' '.$word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return array_slice($lines ?: [$text], 0, 3);
    }
}
