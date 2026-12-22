<?php

namespace App\Support;

/** Categories, payment methods and VAT rates of the installed company pack. */
class Catalog
{
    public static function categories(): array
    {
        return (array) setting('categories', []);
    }

    public static function category(?string $key): ?array
    {
        return collect(self::categories())->firstWhere('key', $key);
    }

    public static function categoryName(?string $key): string
    {
        $c = self::category($key);

        return $c ? loc($c['name']) : (string) $key;
    }

    public static function paymentMethods(): array
    {
        return (array) setting('payment_methods', []);
    }

    public static function paymentName(?string $key): string
    {
        $m = collect(self::paymentMethods())->firstWhere('key', $key);

        return $m ? loc($m['name']) : (string) $key;
    }

    /** In hundredths of a percent, the first being the default. */
    public static function vatRates(): array
    {
        return (array) setting('vat_rates', [2400, 1300, 600, 0]);
    }
}
