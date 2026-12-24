<?php

namespace Tests;

use App\Models\Department;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Packs\PackLoader;
use App\Services\Requests;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Install the public demo pack (fictional company) as test data. */
    protected function installDemo(): void
    {
        app(PackLoader::class)->install(base_path('packs/demo'));
        app(Settings::class)->flush();
    }

    protected function person(string $local): User
    {
        return User::where('email', str_contains($local, '@') ? $local : $local.'@helios-foods.example')->firstOrFail();
    }

    protected function department(string $key): Department
    {
        return Department::where('key', $key)->firstOrFail();
    }

    /** A draft with one line of 2 × 100.00. */
    protected function draft(string $who = 'operator', array $data = [], ?array $lines = null): PurchaseRequest
    {
        $user = $this->person($who);

        return app(Requests::class)->save(null, $user, $data + [
            'type' => 'purchase', 'document_type' => 'invoice', 'supplier' => 'Example Supplies', 'justification' => 'Needed.',
            'department_id' => $user->departments()->value('departments.id'), 'category' => 'it',
        ], $lines ?? [['description' => 'Scanner', 'quantity' => 2000, 'unit_price' => 10000, 'vat_rate' => 2400]]);
    }

    protected function sign(PurchaseRequest $r, string $who): void
    {
        app(Requests::class)->approve($r, $this->person($who), $r->current_step, $r->round);
    }

    protected function enableMail(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'purchases@helios-foods.example']);
        app(Settings::class)->set('mail', ['sending_enabled' => true]);
        app(Settings::class)->flush();
    }
}
