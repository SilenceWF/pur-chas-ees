<?php

namespace App\Packs;

use App\Models\Department;
use App\Models\PurchaseRequest;
use App\Services\Audit;
use App\Services\Flow;
use App\Services\Privacy;
use App\Services\Roster;
use App\Support\Catalog;
use App\Support\Forms;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use ZipArchive;

/**
 * Reads a company pack (a folder or a .zip of one), validates it and loads it into the
 * database. Installing is idempotent: records are matched on stable keys and updated, and
 * nothing that holds request history is ever deleted.
 *
 * See docs/PACK_GUIDE.md for the format.
 */
class PackLoader
{
    public const FONTS = ['commissioner', 'manrope'];

    private const COLOR_KEYS = ['primary', 'primary_dark', 'on_primary', 'header', 'canvas', 'surface'];

    private array $errors = [];

    public function __construct(private Settings $settings, private Roster $roster) {}

    /** Resolve a folder or zip to a pack folder (the one containing pack.yaml). */
    public function resolve(string $path): string
    {
        if (is_file($path)) {
            $target = storage_path('app/pack-uploads/'.Str::random(12));
            File::ensureDirectoryExists($target);
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                throw new PackException([__('pack.errors.bad_zip')]);
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_contains($name, '..') || str_starts_with($name, '/')) {
                    throw new PackException([__('pack.errors.bad_zip')]);
                }
            }
            $zip->extractTo($target);
            $zip->close();
            $path = $target;
        }

        if (! is_dir($path)) {
            throw new PackException([__('pack.errors.not_found', ['path' => $path])]);
        }
        if (is_file($path.'/pack.yaml')) {
            return $path;
        }
        // Zips usually wrap the pack in one top-level folder.
        foreach (File::directories($path) as $dir) {
            if (is_file($dir.'/pack.yaml')) {
                return $dir;
            }
        }

        throw new PackException([__('pack.errors.no_manifest')]);
    }

    /** Parse and validate. Returns the parsed pack; throws PackException listing every problem. */
    public function read(string $path): array
    {
        $dir = $this->resolve($path);
        $this->errors = [];

        $pack = [
            'dir' => $dir,
            'manifest' => $this->yaml($dir, 'pack.yaml') ?? [],
            'departments' => $this->yaml($dir, 'departments.yaml', optional: true) ?? [],
            'people' => is_file($dir.'/people.csv') ? $this->roster->read($dir.'/people.csv', 'csv') : [],
            'categories' => $this->yaml($dir, 'categories.yaml', optional: true) ?? [],
            'flow' => $this->yaml($dir, 'flow.yaml', optional: true) ?? [],
            'forms' => $this->yaml($dir, 'forms.yaml', optional: true) ?? [],
        ];

        $this->validate($pack);

        if ($this->errors) {
            throw new PackException($this->errors);
        }

        return $pack;
    }

    /** Install a pack. Returns counts of what was loaded. */
    public function install(string $path): array
    {
        $pack = $this->read($path);
        $m = $pack['manifest'];

        $summary = DB::transaction(function () use ($pack) {
            $this->storeSettings($pack);

            $departmentIds = [];
            foreach (array_values($pack['departments']) as $i => $d) {
                $departmentIds[$d['key']] = Department::updateOrCreate(['key' => $d['key']], [
                    'name' => $this->tr($d['name']),
                    'color' => strtoupper($d['color'] ?? '#64748B'),
                    'notify_email' => isset($d['notify_email']) ? strtolower((string) $d['notify_email']) : null,
                    'sort_order' => $i + 1,
                ])->id;
            }

            [$created, $updated] = $this->roster->apply($pack['people']);

            return [
                'departments' => count($pack['departments']),
                'people_created' => $created,
                'people_updated' => $updated,
                'categories' => count($pack['categories']),
            ];
        });

        Audit::log('pack.installed', null, ['slug' => $m['slug'], 'version' => $m['version'] ?? null] + $summary);

        return $summary;
    }

    private function storeSettings(array $pack): void
    {
        $m = $pack['manifest'];
        $dir = $pack['dir'];

        // A logo or favicon uploaded in Admin → Settings wins over the pack's.
        $current = (array) $this->settings->get('branding', []);
        $files = [];
        foreach (['logo', 'favicon'] as $kind) {
            $keepAdmin = ($current[$kind.'_source'] ?? null) === 'admin';
            $files[$kind] = $keepAdmin ? ($current[$kind] ?? null) : null;
            $files[$kind.'_source'] = $keepAdmin ? 'admin' : null;
            $source = $m['branding'][$kind] ?? null;
            if (! $keepAdmin && $source && is_file($dir.'/'.$source)) {
                $files[$kind] = $kind.'.'.strtolower(pathinfo($source, PATHINFO_EXTENSION));
                File::ensureDirectoryExists(storage_path('app/pack/branding'));
                File::copy($dir.'/'.$source, storage_path('app/pack/branding/'.$files[$kind]));
            }
        }

        $this->settings->set('pack', ['slug' => $m['slug'], 'version' => (string) ($m['version'] ?? '1'), 'installed_at' => now()->toIso8601String()]);
        $this->settings->set('company', $m['company']);
        $this->settings->set('locales', array_values($m['locales'] ?? ['el', 'en']));
        $this->settings->set('default_locale', $m['default_locale'] ?? ($m['locales'][0] ?? 'el'));
        $this->settings->set('timezone', $m['timezone'] ?? 'Europe/Athens');
        $this->settings->set('branding', array_filter($files + [
            'font' => $m['branding']['font'] ?? 'commissioner',
            'colors' => self::normaliseColors((array) ($m['branding']['colors'] ?? [])),
        ], fn ($v) => $v !== null));
        $this->settings->set('currency', strtoupper($m['currency'] ?? 'EUR'));
        $this->settings->set('numbering', [
            'format' => $m['numbering']['format'] ?? '{year}-{seq:3}',
            'start' => (int) ($m['numbering']['start'] ?? 1),
        ]);
        $this->settings->set('retention', array_map('intval', (array) ($m['retention'] ?? [])));
        $this->storeLists($pack);
        $this->storeForms($pack);
    }

    /** Lists, forms and chains that an admin has changed in the app are left as they are. */
    private function storeLists(array $pack): void
    {
        if ($this->settings->customised('lists')) {
            return;
        }
        $m = $pack['manifest'];
        $named = fn (array $list) => array_map(fn ($p) => ['key' => $p['key'], 'name' => $this->tr($p['name'])], array_values($list));
        $this->settings->set('vat_rates', array_map(fn ($v) => (int) round($v * 100), array_values($m['vat_rates'] ?? [24, 13, 6, 0])));
        $this->settings->set('payment_methods', $named($m['payment_methods'] ?? []));
        $this->settings->set('return_methods', isset($m['return_methods']) ? $named($m['return_methods']) : Catalog::RETURN_METHODS);
        $this->settings->set('categories', array_map(fn ($c) => array_filter([
            'key' => $c['key'],
            'name' => $this->tr($c['name']),
            'code' => isset($c['code']) ? (string) $c['code'] : null,
            'limit' => isset($c['limit']) ? Money::parse($c['limit'], 2, 'en') : null,
            'quote_required' => ! empty($c['quote_required']),
        ], fn ($v) => $v !== null), array_values($pack['categories'])));
    }

    private function storeForms(array $pack): void
    {
        $forms = (array) $this->settings->get('forms', []);
        $current = (array) $this->settings->get('flow', []);
        $flow = [];
        foreach (PurchaseRequest::TYPES as $type) {
            if (! $this->settings->customised('forms.'.$type)) {
                unset($forms[$type]);
                if (isset($pack['forms'][$type])) {
                    $forms[$type] = Forms::normalise($type, $this->formInput($type, $pack['forms'][$type]))[0];
                }
            }
            $handler = $type === 'purchase' ? 'ordering_department' : 'payout_department';
            $kept = $this->settings->customised('flow.'.$type);
            $steps = $pack['flow'][$type] ?? Flow::DEFAULTS[$type];
            $flow[$type] = $kept ? ($current[$type] ?? $current['steps'] ?? Flow::DEFAULTS[$type]) : Flow::normalise($this->stepInput($steps), $this->departmentKeys($pack))[0];
            $flow[$handler] = $kept ? ($current[$handler] ?? null) : ($pack['flow'][$handler] ?? ($type === 'purchase' ? 'procurement' : 'hr'));
        }
        $custom = $this->settings->customised('flow.purchase') || $this->settings->customised('flow.reimbursement');
        $flow['fallback'] = $custom ? ($current['fallback'] ?? Flow::FALLBACK) : ($pack['flow']['fallback'] ?? Flow::FALLBACK);
        $this->settings->set('forms', $forms);
        $this->settings->set('flow', $flow);
    }

    /** A pack's form may name only what it changes: the rest of the standard form is kept. */
    private function formInput(string $type, array $form): array
    {
        $default = Forms::defaults($type);
        $known = array_column($default['fields'], null, 'key');
        $fields = [];
        foreach ((array) ($form['fields'] ?? []) as $f) {
            $f = (array) $f;
            $fields[] = array_merge($known[$f['key'] ?? ''] ?? [], $f);
        }

        return array_merge($default, $form, ['fields' => $fields ?: $default['fields']]);
    }

    /** Amounts in YAML are numbers or "1000.50": written the English way. */
    private function stepInput(array $steps): array
    {
        return array_map(function ($s) {
            if (isset($s['min_amount'])) {
                $s['min_amount'] = (float) $s['min_amount'];
            }

            return $s;
        }, array_values($steps));
    }

    private function departmentKeys(array $pack): array
    {
        return array_values(array_unique(array_merge(array_column($pack['departments'], 'key'), Department::existingKeys())));
    }

    /**
     * Colours are given per theme (colors.light / colors.dark). A flat list is read as the
     * light theme; the dark theme then falls back to the built-in dark palette.
     */
    public static function normaliseColors(array $colors): array
    {
        if (! isset($colors['light']) && ! isset($colors['dark'])) {
            $colors = ['light' => $colors];
        }

        return [
            'light' => array_change_key_case((array) ($colors['light'] ?? [])),
            'dark' => array_change_key_case((array) ($colors['dark'] ?? [])),
        ];
    }

    private function validate(array &$pack): void
    {
        $m = $pack['manifest'];
        foreach (['slug', 'company.name', 'locales'] as $key) {
            if (blank(data_get($m, $key))) {
                $this->errors[] = "pack.yaml: '$key' is required.";
            }
        }
        if (isset($m['slug']) && ! preg_match('/^[a-z0-9][a-z0-9_-]*$/', (string) $m['slug'])) {
            $this->errors[] = "pack.yaml: 'slug' may contain only lowercase letters, digits, '-' and '_'.";
        }
        foreach (self::normaliseColors((array) data_get($m, 'branding.colors', [])) as $theme => $colors) {
            foreach ($colors as $name => $hex) {
                if (! in_array($name, self::COLOR_KEYS, true)) {
                    $this->errors[] = "pack.yaml: branding.colors.$theme.$name is not a known colour (".implode(', ', self::COLOR_KEYS).').';
                } elseif (! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $hex)) {
                    $this->errors[] = "pack.yaml: branding.colors.$theme.$name must be a 6-digit hex colour like #F08A24.";
                }
            }
        }
        if (isset($m['branding']['font']) && ! in_array($m['branding']['font'], self::FONTS, true)) {
            $this->errors[] = 'pack.yaml: branding.font must be one of: '.implode(', ', self::FONTS).'.';
        }
        foreach (['logo', 'favicon'] as $kind) {
            $file = $m['branding'][$kind] ?? null;
            if ($file && ! is_file($pack['dir'].'/'.$file)) {
                $this->errors[] = "pack.yaml: branding.$kind '$file' was not found in the pack.";
            }
        }

        $keys = [];
        foreach (array_values($pack['departments']) as $i => $d) {
            $where = 'departments.yaml item '.($i + 1);
            if (blank($d['key'] ?? null) || blank($d['name'] ?? null)) {
                $this->errors[] = "$where: 'key' and 'name' are required.";

                continue;
            }
            if (! preg_match('/^[a-z0-9_-]+$/', (string) $d['key'])) {
                $this->errors[] = "$where: key '{$d['key']}' may contain only lowercase letters, digits, '-' and '_'.";
            }
            if (in_array($d['key'], $keys, true)) {
                $this->errors[] = "$where: duplicate key '{$d['key']}'.";
            }
            $keys[] = $d['key'];
            if (isset($d['color']) && ! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $d['color'])) {
                $this->errors[] = "$where: color must be a 6-digit hex colour.";
            }
            if (isset($d['notify_email']) && ! filter_var($d['notify_email'], FILTER_VALIDATE_EMAIL)) {
                $this->errors[] = "$where: notify_email is not a valid address.";
            }
        }

        array_push($this->errors, ...$this->roster->validate($pack['people'], 'people.csv', $keys));

        $this->validateRequests($pack, $this->departmentKeys($pack));
    }

    private function validateRequests(array $pack, array $departments): void
    {
        $m = $pack['manifest'];
        foreach ((array) ($m['vat_rates'] ?? []) as $rate) {
            if (! is_numeric($rate) || $rate < 0 || $rate > 100) {
                $this->errors[] = 'pack.yaml: vat_rates must be numbers between 0 and 100.';
            }
        }
        if (isset($m['numbering']['format']) && ! preg_match('/\{seq(:\d)?\}/', (string) $m['numbering']['format'])) {
            $this->errors[] = "pack.yaml: numbering.format must contain {seq}, e.g. '{year}-{seq:3}'.";
        }
        foreach (['payment_methods', 'return_methods'] as $list) {
            foreach ((array) ($m[$list] ?? []) as $p) {
                if (blank($p['key'] ?? null) || blank($p['name'] ?? null)) {
                    $this->errors[] = "pack.yaml: every entry of $list needs 'key' and 'name'.";
                }
            }
        }
        foreach ((array) ($m['retention'] ?? []) as $key => $value) {
            if (! array_key_exists($key, Privacy::DEFAULTS) || ! is_int($value) || $value < 0 || ($key !== 'leaver_months' && $value === 0)) {
                $this->errors[] = "pack.yaml: retention.$key is not a known period, or not a positive whole number.";
            }
        }

        $categories = [];
        foreach (array_values($pack['categories']) as $i => $c) {
            $where = 'categories.yaml item '.($i + 1);
            if (blank($c['key'] ?? null) || blank($c['name'] ?? null) || in_array($c['key'] ?? '', $categories, true)) {
                $this->errors[] = "$where: a unique 'key' and a 'name' are required.";

                continue;
            }
            if (isset($c['limit']) && ! Money::parse($c['limit'], 2, 'en')) {
                $this->errors[] = "$where: limit must be an amount above zero, like 500 or 99.90.";
            }
            $categories[] = $c['key'];
        }

        if (isset($pack['flow']['steps'])) {
            $this->errors[] = "flow.yaml: 'steps' is now two lists, 'purchase' and 'reimbursement'.";
        }
        foreach (PurchaseRequest::TYPES as $type) {
            foreach (Flow::normalise($this->stepInput($pack['flow'][$type] ?? Flow::DEFAULTS[$type]), $departments)[1] as $error) {
                $this->errors[] = "flow.yaml ($type): $error";
            }
            if (isset($pack['forms'][$type])) {
                foreach (Forms::normalise($type, $this->formInput($type, $pack['forms'][$type]))[1] as $error) {
                    $this->errors[] = "forms.yaml ($type): $error";
                }
            }
        }
        foreach (['ordering_department' => 'procurement', 'payout_department' => 'hr'] as $key => $default) {
            $department = $pack['flow'][$key] ?? $default;
            if (! in_array($department, $departments, true)) {
                $this->errors[] = "flow.yaml: $key '$department' is not a department.";
            }
        }
        if (! Flow::validApprover($pack['flow']['fallback'] ?? Flow::FALLBACK, $departments)) {
            $this->errors[] = "flow.yaml: fallback must be 'department:<key>' or 'lead:<key>' of an existing department.";
        }
    }

    private function yaml(string $dir, string $file, bool $optional = false): ?array
    {
        $path = $dir.'/'.$file;
        if (! is_file($path)) {
            if (! $optional) {
                $this->errors[] = "$file: file is missing.";
            }

            return null;
        }
        try {
            $data = Yaml::parseFile($path);
        } catch (ParseException $e) {
            $this->errors[] = "$file: ".$e->getMessage();

            return null;
        }

        return is_array($data) ? $data : [];
    }

    /** Normalise a translatable value to a locale map. */
    private function tr(mixed $value): array
    {
        return is_array($value) ? $value : [$this->settings->get('default_locale', 'el') => (string) $value];
    }
}
