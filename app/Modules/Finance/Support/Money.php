<?php

namespace App\Modules\Finance\Support;

/** Integer-paisa money helpers. No floats ever touch money. */
final class Money
{
    /** Format paisa as a decimal string for provider APIs, e.g. 11050 -> "110.50", 11000 -> "110". */
    public static function toDecimalString(int $paisa, bool $trimZeros = true): string
    {
        $sign = $paisa < 0 ? '-' : '';
        $abs = abs($paisa);
        $whole = intdiv($abs, 100);
        $frac = $abs % 100;
        if ($frac === 0 && $trimZeros) {
            return $sign.$whole;
        }

        return sprintf('%s%d.%02d', $sign, $whole, $frac);
    }

    /** Parse a provider decimal string ("110.50", "20.0", "100") into paisa, half-up beyond 2dp. */
    public static function fromDecimalString(string $value): int
    {
        $value = trim(str_replace(',', '', $value));
        if (! preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            throw new \InvalidArgumentException("Invalid money amount: {$value}");
        }
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');
        [$whole, $frac] = array_pad(explode('.', $value, 2), 2, '');
        $frac = str_pad($frac, 3, '0');
        $paisa = ((int) $whole) * 100 + (int) substr($frac, 0, 2);
        if ((int) $frac[2] >= 5) {
            $paisa++;
        }

        return $negative ? -$paisa : $paisa;
    }

    /** percent of an amount using basis points, half-up rounding. */
    public static function percentBps(int $amountPaisa, int $bps): int
    {
        return intdiv($amountPaisa * $bps + 5000, 10000);
    }

    /**
     * Convert paisa by a decimal-string rate (quote per 1 base major unit),
     * half-up, using bcmath string arithmetic only.
     */
    public static function convert(int $paisa, string $rate): int
    {
        if (! preg_match('/^\d+(\.\d+)?$/', trim($rate))) {
            throw new \InvalidArgumentException("Invalid exchange rate: {$rate}");
        }
        // paisa * rate, rounded half-up to integer paisa.
        $product = bcmul((string) $paisa, trim($rate), 6);

        return (int) bcadd($product, '0.5', 0);
    }

    public static function format(int $paisa, string $currency = 'NPR'): string
    {
        return $currency.' '.number_format($paisa / 100, 2);
    }
}
