<?php

namespace App\Support;

/**
 * The company's lists: categories, payment methods, return methods and VAT rates (Admin → Lists,
 * or the company pack). An entry that a request uses is switched off, never deleted.
 */
class Catalog
{
    public const RETURN_METHODS = [
        ['key' => 'cash', 'name' => ['el' => 'Μετρητά', 'en' => 'Cash']],
        ['key' => 'salary', 'name' => ['el' => 'Με τη μισθοδοσία', 'en' => 'With my salary']],
    ];

    public static function categories(): array
    {
        return (array) setting('categories', []);
    }

    public static function paymentMethods(): array
    {
        return (array) setting('payment_methods', []);
    }

    public static function returnMethods(): array
    {
        return (array) setting('return_methods', self::RETURN_METHODS);
    }

    /** What can be chosen now; $current stays on offer even when it has been switched off since. */
    public static function choices(array $list, ?string $current = null): array
    {
        return array_values(array_filter($list, fn ($i) => ($i['active'] ?? true) || $i['key'] === $current));
    }

    public static function category(?string $key): ?array
    {
        return collect(self::categories())->firstWhere('key', $key);
    }

    public static function categoryName(?string $key): string
    {
        return self::name(self::categories(), $key);
    }

    public static function paymentName(?string $key): string
    {
        return self::name(self::paymentMethods(), $key);
    }

    public static function returnName(?string $key): string
    {
        return self::name(self::returnMethods(), $key);
    }

    /** In hundredths of a percent, the first being the default. */
    public static function vatRates(): array
    {
        return (array) setting('vat_rates', [2400, 1300, 600, 0]);
    }

    private static function name(array $list, ?string $key): string
    {
        $item = collect($list)->firstWhere('key', $key);

        return $item ? loc($item['name']) : (string) $key;
    }
}
