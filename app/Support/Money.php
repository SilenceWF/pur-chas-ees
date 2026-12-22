<?php

namespace App\Support;

/**
 * Amounts are integers (cents) everywhere; this is the only place that reads and writes them as
 * text. Greek writes 1.234,56 and English 1,234.56, and people type either.
 */
class Money
{
    /** Read a typed number into an integer with $decimals places; null when it is not a number. */
    public static function parse(mixed $value, int $decimals = 2, ?string $locale = null): ?int
    {
        $s = preg_replace('/[\s\x{00A0}€]/u', '', trim((string) $value));
        if ($s === '' || ! preg_match('/^\d[\d.,]*$/', $s)) {
            return null;
        }
        $thousands = ($locale ?? app()->getLocale()) === 'el' ? '.' : ',';
        $dot = strrpos($s, '.');
        $comma = strrpos($s, ',');
        if ($dot !== false && $comma !== false) {
            $decimal = $dot > $comma ? '.' : ',';
        } elseif ($dot === false && $comma === false) {
            $decimal = null;
        } else {
            $sep = $dot !== false ? '.' : ',';
            $grouped = preg_match('/^\d{1,3}('.preg_quote($sep, '/').'\d{3})+$/', $s);
            $decimal = ($grouped && ($sep === $thousands || substr_count($s, $sep) > 1)) ? null : $sep;
        }
        if ($decimal === null) {
            $int = str_replace(['.', ','], '', $s);
            $frac = '';
        } else {
            $at = strrpos($s, $decimal);
            $int = str_replace(['.', ','], '', substr($s, 0, $at));
            $frac = substr($s, $at + 1);
        }
        if (strlen($int) > 11 || strlen(rtrim($frac, '0')) > $decimals) {
            return null;
        }

        return (int) ($int.str_pad(substr($frac, 0, $decimals), $decimals, '0'));
    }

    public static function format(?int $cents, bool $symbol = true): string
    {
        if ($cents === null) {
            return '—';
        }
        [$dec, $thousands] = app()->getLocale() === 'el' ? [',', '.'] : ['.', ','];
        $currency = (string) setting('currency', 'EUR');

        return number_format($cents / 100, 2, $dec, $thousands).($symbol ? ' '.($currency === 'EUR' ? '€' : $currency) : '');
    }

    /** A quantity or a VAT rate without trailing zeros. */
    public static function number(int $value, int $decimals): string
    {
        $s = number_format($value / (10 ** $decimals), $decimals, app()->getLocale() === 'el' ? ',' : '.', '');

        return str_contains($s, ',') || str_contains($s, '.') ? rtrim(rtrim($s, '0'), ',.') : $s;
    }

    /** Line amounts. With an invoice the unit price is before VAT; on a retail receipt it is what is paid. */
    public static function line(int $quantity, int $unitPrice, ?int $vatRate): array
    {
        $amount = (int) round($quantity * $unitPrice / 1000);
        if ($vatRate === null) {
            return ['net' => $amount, 'vat' => null, 'gross' => $amount];
        }
        $vat = (int) round($amount * $vatRate / 10000);

        return ['net' => $amount, 'vat' => $vat, 'gross' => $amount + $vat];
    }
}
