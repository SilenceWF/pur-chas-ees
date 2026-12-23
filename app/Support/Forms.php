<?php

namespace App\Support;

use App\Models\PurchaseRequest;

/**
 * What each of the two forms asks. The standard definition is here; a company changes it in
 * Admin → Forms (or forms.yaml in its pack): rename, hide, require and reorder the built-in
 * fields, and add fields of its own.
 */
class Forms
{
    public const FIELD_TYPES = ['text', 'textarea', 'number', 'date', 'select', 'checkbox'];

    /** Approvals and the lists of requests depend on these: they stay on and required. */
    public const LOCKED = ['department', 'supplier'];

    /** Fields the form shows in a section of their own rather than among the details. */
    public const OWN_SECTION = ['payment_method', 'return_method'];

    /** Optional columns of the items table. */
    public const COLUMNS = ['product_code', 'monthly_consumption'];

    public static function defaults(string $type): array
    {
        $field = fn (string $key, string $kind, string $el, string $en, bool $required = false, bool $wide = false) => [
            'key' => $key, 'type' => $kind, 'builtin' => true, 'label' => ['el' => $el, 'en' => $en], 'hint' => [],
            'enabled' => true, 'required' => $required, 'wide' => $wide,
        ];
        $department = $field('department', 'select', 'Τμήμα', 'Department', true) + ['own_only' => false];
        $category = $field('category', 'select', 'Κατηγορία', 'Category', true);
        $notes = $field('notes', 'textarea', 'Παρατηρήσεις', 'Notes', false, true);

        if ($type === 'reimbursement') {
            return [
                'title' => ['el' => 'Πλήρωσα από την τσέπη μου', 'en' => 'I paid for something'],
                'pdf_title' => ['el' => 'Αίτηση απόδοσης εξόδων', 'en' => 'Expense reimbursement request'],
                'summary' => [
                    'el' => 'Αγοράσατε κάτι για τη δουλειά με δικά σας χρήματα; Στείλτε την απόδειξη και πάρτε τα χρήματα πίσω.',
                    'en' => 'Bought something for work with your own money? Send the receipt and get it back.',
                ],
                'fields' => [
                    $department, $category,
                    $field('supplier', 'text', 'Από πού αγοράσατε', 'Where you bought it', true),
                    $field('needed_by', 'date', 'Ημερομηνία αγοράς', 'Date of purchase', true),
                    $field('justification', 'textarea', 'Γιατί το αγοράσατε', 'What it was for', true, true),
                    $notes,
                    $field('return_method', 'select', 'Συμφωνημένος τρόπος επιστροφής', 'Agreed return method', true),
                ],
                'columns' => ['product_code' => false, 'monthly_consumption' => false],
            ];
        }

        return [
            'title' => ['el' => 'Αίτηση παραγγελίας υλικών', 'en' => 'Purchase request'],
            'pdf_title' => ['el' => 'Αίτηση παραγγελίας υλικών', 'en' => 'Material order request'],
            'summary' => [
                'el' => 'Χρειάζεστε υλικά ή υπηρεσία; Ζητήστε έγκριση πριν γίνει η αγορά.',
                'en' => 'Need materials or a service? Get it approved before anything is bought.',
            ],
            'fields' => [
                $department, $category,
                $field('supplier', 'text', 'Προμηθευτής', 'Supplier', true),
                $field('needed_by', 'date', 'Επιθυμητή ημ. παράδοσης', 'Desired delivery date'),
                $field('justification', 'textarea', 'Τεκμηρίωση αναγκαιότητας', 'Why it is needed', true, true),
                $notes,
                $field('payment_method', 'select', 'Συμφωνημένος τρόπος πληρωμής', 'Agreed payment method'),
            ],
            'columns' => ['product_code' => true, 'monthly_consumption' => true],
        ];
    }

    /** The definition in force. Built-in fields added by an update appear at the end. */
    public static function get(string $type): array
    {
        $type = in_array($type, PurchaseRequest::TYPES, true) ? $type : 'purchase';
        $default = self::defaults($type);
        $stored = setting('forms.'.$type);
        if (! is_array($stored) || empty($stored['fields'])) {
            return $default;
        }
        $known = array_column($default['fields'], null, 'key');
        $fields = [];
        foreach ($stored['fields'] as $f) {
            if (isset($known[$f['key']])) {
                $fields[$f['key']] = array_merge($known[$f['key']], $f);
            } elseif (empty($f['builtin'])) {
                $fields[$f['key']] = $f;
            }
        }

        return array_merge($default, $stored, ['fields' => array_values($fields + $known)]);
    }

    public static function field(string $type, string $key): ?array
    {
        return collect(self::get($type)['fields'])->firstWhere('key', $key);
    }

    public static function label(string $type, string $key): string
    {
        $field = self::field($type, $key);

        return $field ? loc($field['label']) : $key;
    }

    public static function on(string $type, string $key): bool
    {
        return (bool) (self::field($type, $key)['enabled'] ?? false);
    }

    /** The company's own fields that are switched on. */
    public static function custom(string $type): array
    {
        return array_values(array_filter(self::get($type)['fields'], fn ($f) => empty($f['builtin']) && $f['enabled']));
    }

    /**
     * Check and tidy a definition typed in the editor or read from a pack.
     *
     * @return array{0: array, 1: string[]} the definition and what is wrong with it
     */
    public static function normalise(string $type, array $input): array
    {
        $default = self::defaults($type);
        $known = array_column($default['fields'], null, 'key');
        $errors = [];
        $fields = [];
        foreach (array_values((array) ($input['fields'] ?? [])) as $i => $raw) {
            $raw = (array) $raw;
            $key = (string) ($raw['key'] ?? '');
            if ($key === '') {
                $key = 'f_'.bin2hex(random_bytes(4));
            }
            if (! preg_match('/^[a-z0-9_]{1,40}$/', $key) || isset($fields[$key])) {
                $errors[] = __('admin.forms.errors.key', ['n' => $i + 1]);

                continue;
            }
            $builtin = $known[$key] ?? null;
            $label = self::texts($raw['label'] ?? [], 80);
            if (! $label && ! $builtin) {
                $errors[] = __('admin.forms.errors.label', ['n' => $i + 1]);

                continue;
            }
            $locked = in_array($key, self::LOCKED, true);
            $field = [
                'key' => $key,
                'type' => $builtin['type'] ?? (string) ($raw['type'] ?? 'text'),
                'builtin' => (bool) $builtin,
                'label' => $label ?: $builtin['label'],
                'hint' => self::texts($raw['hint'] ?? [], 200),
                'enabled' => $locked || filter_var($raw['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'required' => $locked || filter_var($raw['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'wide' => filter_var($raw['wide'] ?? ($builtin['wide'] ?? false), FILTER_VALIDATE_BOOLEAN),
            ];
            if ($key === 'department') {
                $field['own_only'] = filter_var($raw['own_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
            if (! $builtin) {
                if (! in_array($field['type'], self::FIELD_TYPES, true)) {
                    $errors[] = __('admin.forms.errors.type', ['field' => loc($field['label'])]);

                    continue;
                }
                if ($field['type'] === 'select') {
                    $field['source'] = ($raw['source'] ?? '') === 'departments' ? 'departments' : 'options';
                    $field['options'] = $field['source'] === 'options' ? self::options((array) ($raw['options'] ?? [])) : [];
                    if ($field['source'] === 'options' && ! $field['options']) {
                        $errors[] = __('admin.forms.errors.options', ['field' => loc($field['label'])]);
                    }
                }
            }
            $fields[$key] = $field;
        }

        $columns = [];
        foreach (self::COLUMNS as $column) {
            $columns[$column] = filter_var($input['columns'][$column] ?? $default['columns'][$column], FILTER_VALIDATE_BOOLEAN);
        }

        return [[
            'title' => self::texts($input['title'] ?? [], 80) ?: $default['title'],
            'summary' => self::texts($input['summary'] ?? [], 300) ?: $default['summary'],
            'pdf_title' => self::texts($input['pdf_title'] ?? [], 80) ?: $default['pdf_title'],
            'fields' => array_values($fields + $known),
            'columns' => $columns,
        ], $errors];
    }

    /** A text per language; a plain string (in a pack) counts for the company's language. */
    public static function texts(mixed $value, int $max): array
    {
        if (is_string($value)) {
            $value = [(string) setting('default_locale', 'el') => $value];
        }

        return array_filter(array_map(fn ($v) => mb_substr(trim((string) $v), 0, $max), array_intersect_key((array) $value, ['el' => 1, 'en' => 1])), fn ($v) => $v !== '');
    }

    /** @return array<int, array{key: string, name: array}> */
    private static function options(array $input): array
    {
        $options = [];
        foreach ($input as $o) {
            $name = self::texts(is_array($o) ? ($o['name'] ?? $o) : $o, 80);
            if (! $name) {
                continue;
            }
            $key = is_array($o) && preg_match('/^[a-z0-9_-]{1,40}$/', (string) ($o['key'] ?? '')) ? $o['key'] : 'o_'.bin2hex(random_bytes(4));
            $options[$key] = ['key' => $key, 'name' => $name];
        }

        return array_values($options);
    }
}
