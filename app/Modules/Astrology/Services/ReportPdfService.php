<?php

namespace App\Modules\Astrology\Services;

use App\Modules\Astrology\Models\AstrologyReport;
use Illuminate\Support\Facades\Lang;

/**
 * Branded downloadable PDF reports (kundli + matchmaking) with birth
 * details, charts, tables, dasha, interpretation, report date and
 * calculation methodology. Language selection en/ne/hi; Devanagari is
 * transliterated to Latin because core PDF fonts lack those glyphs
 * (documented limitation — see docs/PHASE_5.md).
 */
class ReportPdfService
{
    private const NAVY = [0.067, 0.082, 0.173];   // #11152C

    private const ROYAL = [0.161, 0.141, 0.278];  // #292448

    private const GOLD = [0.769, 0.604, 0.322];   // #C49A52

    private const IVORY = [0.965, 0.945, 0.910];  // #F6F1E8

    private string $locale = 'en';

    public function kundliPdf(AstrologyReport $report, string $locale = 'en'): string
    {
        $this->locale = in_array($locale, ['en', 'ne', 'hi'], true) ? $locale : 'en';
        $data = $report->result;
        $pdf = new PdfWriter;
        $pdf->addPage();
        $y = $this->header($pdf, $this->t('app.astrology.pdf.kundli_title'));

        $birth = $data['birth'] ?? [];
        $y = $this->section($pdf, $y, $this->t('app.astrology.birth_summary'));
        $rows = [
            [$this->t('app.astrology.fields.name'), $birth['name'] ?? ''],
            [$this->t('app.astrology.fields.birth_date'), $birth['birth_date'] ?? ''],
            [$this->t('app.astrology.fields.birth_time'), ($birth['time_unknown'] ?? false)
                ? $this->t('app.astrology.time_unknown') : ($birth['birth_time'] ?? '')],
            [$this->t('app.astrology.fields.birth_place'), $birth['birth_place'] ?? ''],
            [$this->t('app.astrology.fields.coordinates'), sprintf('%.4f, %.4f', $birth['latitude'] ?? 0, $birth['longitude'] ?? 0)],
            [$this->t('app.astrology.fields.timezone'), $birth['timezone'] ?? ''],
            [$this->t('app.astrology.ascendant'), $this->signName($data['ascendant']['sign_key'] ?? '').' '.number_format($data['ascendant']['degree_in_sign'] ?? 0, 2).'°'],
            [$this->t('app.astrology.nakshatra'), ($data['nakshatra']['name'] ?? '').' — '.$this->t('app.astrology.pada').' '.($data['nakshatra']['pada'] ?? '')],
        ];
        $y = $this->keyValueTable($pdf, $y, $rows);
        foreach ($birth['warnings'] ?? [] as $warningKey) {
            $pdf->text(48, $y, '! '.$this->t($warningKey), 9, 'bold', [0.65, 0.2, 0.1]);
            $y += 16;
        }

        // Charts D1 + D9
        $y += 6;
        $y = $this->section($pdf, $y, $this->t('app.astrology.charts'));
        $style = $report->chart_style;
        $this->drawChart($pdf, 48, $y, 240, $data['charts']['D1'] ?? null, $style, 'D1 '.$this->t('app.astrology.rashi_chart'));
        $this->drawChart($pdf, 308, $y, 240, $data['charts']['D9'] ?? null, $style, 'D9 '.$this->t('app.astrology.navamsa_chart'));
        $y += 268;

        // Planet table
        $y = $this->section($pdf, $y, $this->t('app.astrology.planetary_positions'));
        $y = $this->table($pdf, $y,
            [$this->t('app.astrology.planet'), $this->t('app.astrology.sign'), $this->t('app.astrology.degree'), $this->t('app.astrology.house'), $this->t('app.astrology.nakshatra'), $this->t('app.astrology.pada'), 'R'],
            collect($data['planets'] ?? [])->map(fn (array $p) => [
                $this->t('app.astrology.planets.'.$p['key']),
                $this->signName($p['sign_key']),
                number_format($p['degree_in_sign'], 2).'°',
                (string) ($p['house'] ?? ''),
                $p['nakshatra'],
                (string) $p['pada'],
                $p['retrograde'] ? 'R' : '',
            ])->all(),
            [110, 90, 70, 55, 110, 40, 24],
        );

        // Dasha
        $pdf->addPage();
        $y = $this->header($pdf, $this->t('app.astrology.dasha'));
        $current = $data['dasha']['current'] ?? null;
        if ($current) {
            $pdf->text(48, $y, $this->t('app.astrology.current_dasha').': '
                .$this->t('app.astrology.planets.'.$current['mahadasha']).' / '
                .$this->t('app.astrology.planets.'.($current['antardasha'] ?? '')).' / '
                .$this->t('app.astrology.planets.'.($current['pratyantardasha'] ?? '')), 10, 'bold', self::ROYAL);
            $y += 22;
        }
        $y = $this->table($pdf, $y,
            [$this->t('app.astrology.mahadasha'), $this->t('app.astrology.start'), $this->t('app.astrology.end')],
            collect($data['dasha']['periods'] ?? [])->map(fn (array $p) => [
                $this->t('app.astrology.planets.'.$p['lord']),
                substr($p['start'], 0, 10),
                substr($p['end'], 0, 10),
            ])->all(),
            [180, 150, 150],
        );

        // Yogas + doshas
        $y += 10;
        $y = $this->section($pdf, $y, $this->t('app.astrology.yoga_analysis'));
        foreach ($data['yogas'] ?? [] as $yoga) {
            $mark = $yoga['present'] ? '[x]' : '[ ]';
            $y = $this->wrapped($pdf, $y, "{$mark} ".$this->t($yoga['name_key']).' — '.$this->t($yoga['description_key']), 9);
        }
        $y += 6;
        $y = $this->section($pdf, $y, $this->t('app.astrology.dosha_analysis'));
        foreach ($data['doshas'] ?? [] as $dosha) {
            $mark = $dosha['present'] ? '[x]' : '[ ]';
            $y = $this->wrapped($pdf, $y, "{$mark} ".$this->t($dosha['name_key']).' — '.$this->t($dosha['description_key']), 9);
        }

        // Interpretation + methodology
        $y += 6;
        if ($y > 640) {
            $pdf->addPage();
            $y = $this->header($pdf, $this->t('app.astrology.interpretation_title'));
        } else {
            $y = $this->section($pdf, $y, $this->t('app.astrology.interpretation_title'));
        }
        foreach ($data['interpretation'] ?? [] as $item) {
            $pdf->text(48, $y, $this->t($item['title_key']), 10, 'bold', self::ROYAL);
            $y += 14;
            $params = $item['params'] ?? [];
            if (isset($params['sign'])) {
                $params['sign'] = $this->signName($params['sign']);
            }
            if (isset($params['lord'])) {
                $params['lord'] = $this->t('app.astrology.planets.'.$params['lord']);
            }
            $y = $this->wrapped($pdf, $y, $this->t($item['body_key'], $params), 9.5);
            $y += 6;
        }
        $this->methodology($pdf, $report, $data);

        return $pdf->output();
    }

    public function matchmakingPdf(AstrologyReport $report, string $locale = 'en'): string
    {
        $this->locale = in_array($locale, ['en', 'ne', 'hi'], true) ? $locale : 'en';
        $data = $report->result;
        $pdf = new PdfWriter;
        $pdf->addPage();
        $y = $this->header($pdf, $this->t('app.astrology.pdf.matchmaking_title'));

        foreach ($data['partners'] ?? [] as $i => $partner) {
            $birth = $partner['birth'];
            $pdf->text(48, $y, $this->t('app.astrology.partner').' '.($i + 1).': '.$birth['name']
                .' — '.$birth['birth_date'].' '.($birth['birth_time'] ?? $this->t('app.astrology.time_unknown'))
                .', '.$birth['birth_place'], 10, 'bold', self::ROYAL);
            $y += 16;
            $pdf->text(48, $y, $this->t('app.astrology.moon_sign').': '.$this->signName($partner['moon_sign_key'])
                .' · '.$this->t('app.astrology.nakshatra').': '.$partner['nakshatra'].' ('.$this->t('app.astrology.pada').' '.$partner['pada'].')', 9.5);
            $y += 24;
        }

        $pdf->rect(48, $y, 499, 54, self::IVORY);
        $pdf->centeredText(297, $y + 24, $this->t('app.astrology.matchmaking.total_score'), 11, 'bold', self::ROYAL);
        $pdf->centeredText(297, $y + 46, ($data['total'] ?? 0).' / 36', 20, 'bold', self::NAVY);
        $y += 74;

        $y = $this->table($pdf, $y,
            [$this->t('app.astrology.matchmaking.category'), $this->t('app.astrology.matchmaking.score'), $this->t('app.astrology.matchmaking.maximum')],
            collect($data['categories'] ?? [])->map(fn (array $c) => [
                $this->t($c['name_key']), (string) $c['score'], (string) $c['max'],
            ])->all(),
            [260, 110, 110],
        );

        $y += 10;
        $y = $this->section($pdf, $y, $this->t('app.astrology.dosha_analysis'));
        $y = $this->wrapped($pdf, $y, $this->t('app.astrology.doshas.mangal.name').': '
            .$this->t($data['mangal']['summary_key'] ?? ''), 9.5);
        $y += 6;
        $y = $this->wrapped($pdf, $y, $this->t($data['summary_key'] ?? ''), 10);
        foreach ($data['warnings'] ?? [] as $warningKey) {
            $pdf->text(48, $y + 8, '! '.$this->t($warningKey), 9, 'bold', [0.65, 0.2, 0.1]);
            $y += 24;
        }
        $this->methodology($pdf, $report, $data);

        return $pdf->output();
    }

    private function header(PdfWriter $pdf, string $title): float
    {
        $pdf->rect(0, 0, PdfWriter::PAGE_W, 64, self::NAVY);
        $pdf->rect(0, 64, PdfWriter::PAGE_W, 3, self::GOLD);
        $pdf->text(48, 34, 'ASK ASTRO', 18, 'bold', self::IVORY);
        $pdf->text(48, 52, $this->latin($title), 11, 'regular', self::GOLD);

        return 96.0;
    }

    private function section(PdfWriter $pdf, float $y, string $title): float
    {
        $pdf->text(48, $y, $this->latin($title), 13, 'bold', self::NAVY);
        $pdf->line(48, $y + 6, 547, $y + 6, self::GOLD, 1.2);

        return $y + 24;
    }

    private function keyValueTable(PdfWriter $pdf, float $y, array $rows): float
    {
        foreach ($rows as [$label, $value]) {
            $pdf->text(48, $y, $this->latin((string) $label), 9.5, 'bold', self::ROYAL);
            $pdf->text(220, $y, $this->latin((string) $value), 9.5);
            $y += 17;
        }

        return $y + 4;
    }

    private function table(PdfWriter $pdf, float $y, array $headers, array $rows, array $widths): float
    {
        $x = 48.0;
        $pdf->rect($x, $y - 12, array_sum($widths), 18, self::ROYAL);
        foreach ($headers as $i => $header) {
            $pdf->text($x + 4, $y, $this->latin((string) $header), 8.5, 'bold', self::IVORY);
            $x += $widths[$i];
        }
        $y += 18;
        foreach ($rows as $r => $row) {
            if ($r % 2 === 0) {
                $pdf->rect(48, $y - 11, array_sum($widths), 16, self::IVORY);
            }
            $x = 48.0;
            foreach ($row as $i => $cell) {
                $pdf->text($x + 4, $y, $this->latin((string) $cell), 8.5);
                $x += $widths[$i];
            }
            $y += 16;
        }

        return $y + 6;
    }

    private function wrapped(PdfWriter $pdf, float $y, string $text, float $size = 9.5): float
    {
        $text = $this->latin($text);
        $maxChars = (int) (499 / ($size * 0.52));
        foreach (explode("\n", wordwrap($text, max(20, $maxChars), "\n", true)) as $line) {
            $pdf->text(48, $y, $line, $size);
            $y += $size + 4;
        }

        return $y;
    }

    /** Draw a North (diamond) or South (fixed-sign grid) chart. */
    private function drawChart(PdfWriter $pdf, float $x, float $y, float $size, ?array $chart, string $style, string $title): void
    {
        $pdf->centeredText($x + $size / 2, $y - 4, $this->latin($title), 10, 'bold', self::ROYAL);
        if ($chart === null) {
            return;
        }
        $houses = collect($chart['houses'] ?? [])->keyBy('house');
        $bySign = collect($chart['houses'] ?? [])->keyBy('sign');

        if ($style === 'south') {
            // Fixed sign positions in a 4x4 grid (row, col), Pisces top-left.
            $positions = [11 => [0, 0], 0 => [0, 1], 1 => [0, 2], 2 => [0, 3],
                10 => [1, 0], 3 => [1, 3], 9 => [2, 0], 4 => [2, 3],
                8 => [3, 0], 7 => [3, 1], 6 => [3, 2], 5 => [3, 3]];
            $cell = $size / 4;
            for ($r = 0; $r < 4; $r++) {
                for ($c = 0; $c < 4; $c++) {
                    $pdf->line($x + $c * $cell, $y + $r * $cell, $x + ($c + 1) * $cell, $y + $r * $cell, self::ROYAL, 0.6);
                    $pdf->line($x + $c * $cell, $y + $r * $cell, $x + $c * $cell, $y + ($r + 1) * $cell, self::ROYAL, 0.6);
                }
            }
            $pdf->line($x, $y + $size, $x + $size, $y + $size, self::ROYAL, 0.6);
            $pdf->line($x + $size, $y, $x + $size, $y + $size, self::ROYAL, 0.6);
            foreach ($positions as $sign => [$r, $c]) {
                $house = $bySign->get($sign);
                $cx = $x + $c * $cell;
                $cy = $y + $r * $cell;
                $pdf->text($cx + 4, $cy + 12, (string) ($sign + 1), 7, 'regular', self::GOLD);
                if ($sign === ($chart['ascendant_sign'] ?? -1)) {
                    $pdf->line($cx, $cy, $cx + $cell * 0.45, $cy + $cell * 0.45, self::GOLD, 1.4);
                }
                $label = collect($house['planets'] ?? [])
                    ->map(fn (array $p) => $p['abbr'].($p['retrograde'] ? 'R' : ''))
                    ->implode(' ');
                if ($label !== '') {
                    $pdf->centeredText($cx + $cell / 2, $cy + $cell / 2 + 4, $label, 8, 'bold', self::NAVY);
                }
            }

            return;
        }

        // North Indian: square + diagonals + inner diamond.
        $pdf->line($x, $y, $x + $size, $y, self::ROYAL, 0.8);
        $pdf->line($x, $y + $size, $x + $size, $y + $size, self::ROYAL, 0.8);
        $pdf->line($x, $y, $x, $y + $size, self::ROYAL, 0.8);
        $pdf->line($x + $size, $y, $x + $size, $y + $size, self::ROYAL, 0.8);
        $pdf->line($x, $y, $x + $size, $y + $size, self::ROYAL, 0.6);
        $pdf->line($x + $size, $y, $x, $y + $size, self::ROYAL, 0.6);
        $mid = $size / 2;
        $pdf->line($x + $mid, $y, $x + $size, $y + $mid, self::ROYAL, 0.6);
        $pdf->line($x + $size, $y + $mid, $x + $mid, $y + $size, self::ROYAL, 0.6);
        $pdf->line($x + $mid, $y + $size, $x, $y + $mid, self::ROYAL, 0.6);
        $pdf->line($x, $y + $mid, $x + $mid, $y, self::ROYAL, 0.6);

        // House label anchor points (fractions of size), house 1 top centre.
        $anchors = [
            1 => [0.50, 0.20], 2 => [0.25, 0.08], 3 => [0.08, 0.25], 4 => [0.20, 0.50],
            5 => [0.08, 0.75], 6 => [0.25, 0.92], 7 => [0.50, 0.80], 8 => [0.75, 0.92],
            9 => [0.92, 0.75], 10 => [0.80, 0.50], 11 => [0.92, 0.25], 12 => [0.75, 0.08],
        ];
        foreach ($anchors as $house => [$fx, $fy]) {
            $data = $houses->get($house);
            $cx = $x + $fx * $size;
            $cy = $y + $fy * $size;
            $pdf->centeredText($cx, $cy - 8, (string) (($data['sign'] ?? 0) + 1), 7, 'regular', self::GOLD);
            $label = collect($data['planets'] ?? [])
                ->map(fn (array $p) => $p['abbr'].($p['retrograde'] ? 'R' : ''))
                ->implode(' ');
            if ($label !== '') {
                $pdf->centeredText($cx, $cy + 6, $label, 8, 'bold', self::NAVY);
            }
        }
    }

    private function methodology(PdfWriter $pdf, AstrologyReport $report, array $data): void
    {
        $pdf->addPage();
        $y = $this->header($pdf, $this->t('app.astrology.methodology.title'));
        $method = $data['methodology'] ?? [];
        $rows = [
            [$this->t('app.astrology.methodology.provider'), $report->provider],
            [$this->t('app.astrology.methodology.ayanamsa'), $report->ayanamsa],
            [$this->t('app.astrology.methodology.zodiac'), 'Sidereal'],
            [$this->t('app.astrology.methodology.house_system'), 'Whole sign'],
            [$this->t('app.astrology.pdf.report_date'), $report->created_at?->format('Y-m-d H:i').' UTC'],
            [$this->t('app.astrology.pdf.report_id'), $report->uuid],
        ];
        $y = $this->keyValueTable($pdf, $y, $rows);
        $y = $this->wrapped($pdf, $y + 6, $this->t($method['accuracy_key'] ?? 'app.astrology.methodology.accuracy_builtin'), 9.5);
        if ($this->locale !== 'en') {
            $y = $this->wrapped($pdf, $y + 6, $this->t('app.astrology.pdf.transliteration_note'), 9);
        }
        $this->wrapped($pdf, $y + 12, $this->t('app.astrology.pdf.disclaimer'), 8.5);
    }

    private function t(string $key, array $params = []): string
    {
        $value = Lang::get($key, $params, $this->locale);

        return is_string($value) ? $value : $key;
    }

    private function signName(string $signKey): string
    {
        return $signKey === '' ? '' : $this->t('app.astrology.signs.'.$signKey);
    }

    /**
     * Transliterate Devanagari to Latin for core PDF fonts. Uses ICU when
     * available; otherwise strips non-Latin (labels still readable via
     * the web report). English text passes through unchanged.
     */
    private function latin(string $text): string
    {
        if (! preg_match('/\p{Devanagari}/u', $text)) {
            return $text;
        }
        if (class_exists(\Transliterator::class)) {
            $transliterator = \Transliterator::create('Devanagari-Latin; Latin-ASCII');
            if ($transliterator) {
                return $transliterator->transliterate($text) ?: $text;
            }
        }

        return preg_replace('/\p{Devanagari}+/u', '', $text) ?? $text;
    }
}
