<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PurchaseRequest;
use App\Services\Audit;
use App\Support\Catalog;
use App\Support\Forms;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Admin → Lists: what the drop-downs offer. */
class ListController extends Controller
{
    /** setting key => the column of requests that holds its keys */
    private const LISTS = ['categories' => 'category', 'payment_methods' => 'payment_method', 'return_methods' => 'return_method'];

    public function edit()
    {
        $categories = array_map(fn ($c) => [...$c, 'limit' => isset($c['limit']) ? Money::number($c['limit'], 2) : ''], Catalog::categories());

        return view('admin.lists', [
            'state' => [
                'categories' => array_values(old('categories', $categories)),
                'payment_methods' => array_values(old('payment_methods', Catalog::paymentMethods())),
                'return_methods' => array_values(old('return_methods', Catalog::returnMethods())),
            ],
            'vat' => old('vat_rates', implode(' ', array_map(fn ($r) => Money::number($r, 2), Catalog::vatRates()))),
        ]);
    }

    public function update(Request $request, Settings $settings)
    {
        $input = $request->validate([
            'categories' => 'nullable|array|max:100',
            'payment_methods' => 'nullable|array|max:30',
            'return_methods' => 'nullable|array|max:30',
            'vat_rates' => 'required|string|max:100',
        ]);
        $errors = [];
        $lists = [];
        foreach (self::LISTS as $list => $column) {
            $entries = [];
            foreach (array_values($input[$list] ?? []) as $i => $raw) {
                $name = Forms::texts($raw['name'] ?? [], 80);
                if (! $name) {
                    $errors[] = __('admin.lists.errors.name', ['list' => __('admin.lists.'.$list), 'n' => $i + 1]);

                    continue;
                }
                $key = preg_match('/^[a-z0-9_-]{1,40}$/', (string) ($raw['key'] ?? '')) ? $raw['key'] : $this->newKey($name, $entries, $list, $column);
                $entry = ['key' => $key, 'name' => $name, 'active' => filter_var($raw['active'] ?? true, FILTER_VALIDATE_BOOLEAN)];
                if ($list === 'categories') {
                    if (filled($raw['code'] ?? null)) {
                        $entry['code'] = mb_substr(trim((string) $raw['code']), 0, 40);
                    }
                    if (filled($raw['limit'] ?? null)) {
                        $limit = Money::parse($raw['limit']);
                        if (! $limit) {
                            $errors[] = __('admin.lists.errors.limit', ['name' => loc($name)]);
                        }
                        $entry['limit'] = $limit;
                    }
                    $entry['quote_required'] = filter_var($raw['quote_required'] ?? false, FILTER_VALIDATE_BOOLEAN);
                }
                $entries[$key] = $entry;
            }
            // What a request already uses is only switched off.
            $current = $list === 'categories' ? Catalog::categories() : ($list === 'payment_methods' ? Catalog::paymentMethods() : Catalog::returnMethods());
            $used = PurchaseRequest::whereNotNull($column)->distinct()->pluck($column)->all();
            foreach ($current as $old) {
                if (! isset($entries[$old['key']]) && in_array($old['key'], $used, true)) {
                    $entries[$old['key']] = ['active' => false] + $old;
                }
            }
            $lists[$list] = array_values($entries);
        }

        $rates = [];
        foreach (preg_split('/[\s;%]+|,\s+/', trim($input['vat_rates']), -1, PREG_SPLIT_NO_EMPTY) as $rate) {
            $value = Money::parse(str_replace(',', '.', $rate), 2, 'en');
            if ($value === null || $value > 10000) {
                $errors[] = __('admin.lists.errors.vat');

                break;
            }
            $rates[] = $value;
        }
        if (! $rates && ! $errors) {
            $errors[] = __('admin.lists.errors.vat');
        }
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        foreach ($lists as $list => $entries) {
            $settings->set($list, $entries);
        }
        $settings->set('vat_rates', array_values(array_unique($rates)));
        $settings->customise('lists');
        Audit::log('lists.updated', null, array_map('count', $lists));

        return redirect()->route('admin.lists.edit')->with('status', __('ui.saved'));
    }

    /** A readable key from the name, not already used in this list or by an old request. */
    private function newKey(array $name, array $entries, string $list, string $column): string
    {
        $base = Str::limit(Str::slug($name['en'] ?? reset($name)) ?: 'item', 30, '');
        $taken = array_merge(array_keys($entries), PurchaseRequest::whereNotNull($column)->distinct()->pluck($column)->all(),
            array_column((array) setting($list, $list === 'return_methods' ? Catalog::RETURN_METHODS : []), 'key'));
        $key = $base;
        for ($n = 2; in_array($key, $taken, true); $n++) {
            $key = $base.'-'.$n;
        }

        return $key;
    }
}
