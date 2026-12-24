<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Expense numbers in the company's format, e.g. "{seq:3}" or "{year}-{seq:4}". Never reused. */
class Numbering
{
    public function next(): string
    {
        $format = (string) setting('numbering.format', '{year}-{seq:3}');
        $year = today_local()->format('Y');
        $key = str_contains($format, '{year}') ? 'requests-'.$year : 'requests';

        $value = DB::transaction(function () use ($key) {
            DB::table('counters')->insertOrIgnore(['key' => $key, 'value' => 0]);
            $current = (int) DB::table('counters')->where('key', $key)->lockForUpdate()->value('value');
            $next = max($current + 1, (int) setting('numbering.start', 1));
            DB::table('counters')->where('key', $key)->update(['value' => $next]);

            return $next;
        });

        return preg_replace_callback('/\{seq(?::(\d))?\}/', fn ($m) => str_pad((string) $value, (int) ($m[1] ?? 1), '0', STR_PAD_LEFT),
            str_replace('{year}', $year, $format));
    }
}
