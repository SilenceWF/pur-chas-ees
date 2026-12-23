<?php

namespace Tests\Feature;

use App\Models\PurchaseRequest;
use App\Packs\PackLoader;
use App\Services\Flow;
use App\Support\Catalog;
use App\Support\Forms;
use App\Support\Settings;
use Tests\TestCase;

class FormEditorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    /** The purchase form as the editor posts it, with one field of the company's own. */
    private function editor(array $over = []): array
    {
        $definition = Forms::get('purchase');
        $fields = array_map(fn ($f) => [
            ...$f, 'enabled' => $f['enabled'] ? '1' : '0', 'required' => $f['required'] ? '1' : '0', 'wide' => $f['wide'] ? '1' : '0',
        ], $definition['fields']);
        $fields[] = ['key' => null, 'type' => 'select', 'label' => ['el' => 'Κέντρο κόστους', 'en' => 'Cost centre'], 'source' => 'options',
            'enabled' => '1', 'required' => '1', 'options' => [['key' => null, 'name' => ['el' => 'Γραμμή 1', 'en' => 'Line 1']]]];

        return $over + [
            'title' => $definition['title'], 'summary' => $definition['summary'], 'fields' => $fields,
            'columns' => ['product_code' => '1', 'monthly_consumption' => '0'],
            'steps' => [['key' => 'manager', 'name' => ['el' => 'Προϊστάμενος', 'en' => 'Manager'], 'approver' => 'department_lead']],
            'handler' => 'procurement', 'fallback' => 'department:management',
        ];
    }

    private function request(array $extra): array
    {
        return [
            'type' => 'purchase', 'document_type' => 'invoice', 'supplier' => 'Example Supplies', 'justification' => 'Needed.',
            'department_id' => $this->department('production')->id, 'category' => 'it', 'action' => 'submit', 'extra' => $extra,
            'lines' => [['description' => 'Toner', 'quantity' => '1', 'unit_price' => '10', 'vat_rate' => 2400]],
        ];
    }

    public function test_an_admin_adds_a_required_field_and_old_requests_keep_it(): void
    {
        $this->actingAs($this->person('admin'))->put('/admin/forms/purchase', $this->editor())->assertSessionHasNoErrors();
        app(Settings::class)->flush();
        $field = Forms::custom('purchase')[0];
        $option = $field['options'][0]['key'];
        $this->assertSame(['manager'], array_column(app(Flow::class)->steps('purchase'), 'key'));
        // The other form is as it was.
        $this->assertSame(['manager', 'hr'], array_column(app(Flow::class)->steps('reimbursement'), 'key'));

        $operator = $this->person('operator');
        $this->actingAs($operator)->get('/requests/new')->assertSee('extra['.$field['key'].']', false);
        $this->actingAs($operator)->post('/requests', $this->request([]))->assertSessionHasErrors('extra.'.$field['key']);
        PurchaseRequest::query()->delete();
        $this->actingAs($operator)->post('/requests', $this->request([$field['key'] => 'nonsense']))->assertSessionHasErrors();
        $this->actingAs($operator)->post('/requests', $this->request([$field['key'] => $option]))->assertSessionHasNoErrors();
        $r = PurchaseRequest::sole();
        $this->assertSame('in_approval', $r->status);

        // Removing the field later does not rewrite what was asked and signed.
        $this->actingAs($this->person('admin'))->delete('/admin/forms/purchase')->assertSessionHasNoErrors();
        app(Settings::class)->flush();
        $this->assertSame([], Forms::custom('purchase'));
        $this->actingAs($operator)->get('/requests/'.$r->id)->assertSee('Κέντρο κόστους')->assertSee('Γραμμή 1');
    }

    public function test_locked_fields_stay_and_a_chain_needs_a_real_department(): void
    {
        $input = $this->editor();
        foreach ($input['fields'] as &$f) {
            if (in_array($f['key'], ['supplier', 'notes'], true)) {
                $f['enabled'] = '0';
            }
        }
        $this->actingAs($this->person('admin'))->put('/admin/forms/purchase', $input)->assertSessionHasNoErrors();
        app(Settings::class)->flush();
        $this->assertTrue(Forms::on('purchase', 'supplier'));
        $this->assertFalse(Forms::on('purchase', 'notes'));

        $input['steps'][0]['approver'] = 'department:nowhere';
        $this->actingAs($this->person('admin'))->put('/admin/forms/purchase', $input)->assertSessionHasErrors();
        $this->actingAs($this->person('admin'))->get('/admin/forms/purchase')->assertOk();
        $this->actingAs($this->person('operator'))->put('/admin/forms/purchase', $this->editor())->assertForbidden();
    }

    public function test_lists_are_edited_and_what_is_in_use_is_only_switched_off(): void
    {
        $this->draft();   // uses the "it" category
        $this->actingAs($this->person('admin'))->put('/admin/lists', [
            'categories' => [['key' => null, 'name' => ['el' => 'Καθαρισμός', 'en' => 'Cleaning'], 'limit' => '150', 'active' => '1']],
            'payment_methods' => [],
            'return_methods' => [['key' => 'cash', 'name' => ['el' => 'Μετρητά', 'en' => 'Cash'], 'active' => '1']],
            'vat_rates' => '24 13 6,5 0',
        ])->assertSessionHasNoErrors();
        app(Settings::class)->flush();

        $categories = array_column(Catalog::categories(), null, 'key');
        $this->assertSame(['cleaning', 'it'], array_keys($categories));
        $this->assertSame(15000, $categories['cleaning']['limit']);
        $this->assertFalse($categories['it']['active']);
        $this->assertSame(['cleaning'], array_column(Catalog::choices(Catalog::categories()), 'key'));
        $this->assertSame([2400, 1300, 650, 0], Catalog::vatRates());
    }

    public function test_installing_the_pack_again_keeps_what_was_changed_in_the_app(): void
    {
        $this->actingAs($this->person('admin'))->put('/admin/forms/purchase', $this->editor())->assertSessionHasNoErrors();
        app(Settings::class)->flush();

        app(PackLoader::class)->install(base_path('packs/demo'));
        app(Settings::class)->flush();

        $this->assertCount(1, Forms::custom('purchase'));
        $this->assertSame(['manager'], array_column(app(Flow::class)->steps('purchase'), 'key'));
        $this->assertSame(['manager', 'hr'], array_column(app(Flow::class)->steps('reimbursement'), 'key'));
    }

    public function test_the_department_list_can_be_limited_to_the_persons_own(): void
    {
        $operator = $this->person('operator');
        $this->actingAs($operator)->get('/requests/new')->assertSee('Logistics</option>', false);

        $input = $this->editor();
        $input['fields'][0]['own_only'] = '1';
        $this->actingAs($this->person('admin'))->put('/admin/forms/purchase', $input)->assertSessionHasNoErrors();
        app(Settings::class)->flush();

        $this->actingAs($operator)->get('/requests/new')->assertDontSee('Logistics</option>', false);
    }
}
