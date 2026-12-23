<?php

namespace App\Support;

use App\Models\PurchaseRequest;

/** The filled-in fields of a request, in the order of its form, for the screen and the PDF. */
class RequestFacts
{
    /** @return array<int, array{key: string, label: string, value: string, wide: bool}> */
    public static function of(PurchaseRequest $r): array
    {
        $facts = [];
        // The company's own fields keep the label and text they had when they were filled in.
        $extra = collect($r->extra)->keyBy('key');
        $own = fn (array $x, bool $wide) => ['key' => $x['key'], 'label' => loc($x['label']), 'value' => loc($x['text']), 'wide' => $wide];

        foreach (Forms::get($r->type)['fields'] as $field) {
            $key = $field['key'];
            if (! $field['builtin']) {
                if ($x = $extra->pull($key)) {
                    $facts[] = $own($x, $field['wide']);
                }

                continue;
            }
            $value = match ($key) {
                'department' => $r->department?->label(),
                'category' => $r->category ? Catalog::categoryName($r->category) : null,
                'needed_by' => $r->needed_by?->format('d/m/Y'),
                'payment_method' => $r->payment_method ? Catalog::paymentName($r->payment_method) : null,
                'return_method' => $r->return_method ? Catalog::returnName($r->return_method) : null,
                default => $r->{$key},
            };
            if (filled($value)) {
                $facts[] = ['key' => $key, 'label' => loc($field['label']), 'value' => (string) $value, 'wide' => $field['wide']];
            }
        }
        foreach ($extra as $x) {
            $facts[] = $own($x, ($x['type'] ?? '') === 'textarea');
        }

        return $facts;
    }
}
