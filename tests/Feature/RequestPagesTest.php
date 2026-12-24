<?php

namespace Tests\Feature;

use App\Models\ExportBatch;
use App\Models\PurchaseRequest;
use App\Services\Requests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RequestPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        Storage::fake('local');
    }

    private function form(array $over = []): array
    {
        return $over + [
            'type' => 'purchase', 'document_type' => 'invoice', 'supplier' => 'Example Supplies', 'justification' => 'Needed.',
            'department_id' => $this->department('production')->id, 'category' => 'it', 'action' => 'submit',
            'lines' => [['description' => 'Toner', 'quantity' => '3', 'unit_price' => '1.234,50', 'vat_rate' => 2400]],
        ];
    }

    private function send(array $form): PurchaseRequest
    {
        $this->actingAs($this->person('operator'))->post('/requests', $form)->assertSessionHasNoErrors()->assertRedirect();

        return PurchaseRequest::latest('id')->firstOrFail();
    }

    public function test_an_invoice_has_vat_on_its_own_and_a_receipt_does_not(): void
    {
        $invoice = $this->send($this->form());
        $this->assertSame([370350, 88884, 459234], [$invoice->total_net, $invoice->total_vat, $invoice->total_gross]);
        $this->actingAs($this->person('operator'))->get('/requests/'.$invoice->id)->assertOk()->assertSee('<dt class="text-muted">'.__('ui.request.totals.vat').'</dt>', false);

        $receipt = $this->send($this->form(['document_type' => 'receipt']));
        $this->assertNull($receipt->total_vat);
        $this->assertSame(370350, $receipt->total_gross);
        $this->actingAs($this->person('operator'))->get('/requests/'.$receipt->id)->assertOk()->assertDontSee('<dt class="text-muted">'.__('ui.request.totals.vat').'</dt>', false);
    }

    public function test_who_can_see_a_request_and_its_files(): void
    {
        $r = $this->send($this->form(['files' => [UploadedFile::fake()->image('quote.jpg', 20, 20)], 'files_kind' => 'quote']));
        $document = $r->documents()->sole();

        foreach (['operator', 'production', 'finance', 'auditor', 'admin', 'procurement'] as $who) {
            $this->actingAs($this->person($who))->get('/requests/'.$r->id)->assertOk();
            $this->actingAs($this->person($who))->get('/documents/'.$document->id)->assertOk();
        }
        // Not their department, and it has not reached Management yet.
        foreach (['logistics', 'director', 'it'] as $who) {
            $this->actingAs($this->person($who))->get('/requests/'.$r->id)->assertForbidden();
            $this->actingAs($this->person($who))->get('/documents/'.$document->id)->assertForbidden();
            $this->actingAs($this->person($who))->get('/requests/'.$r->id.'/print.pdf')->assertForbidden();
        }
        $this->actingAs($this->person('operator'))->delete('/documents/'.$document->id)->assertForbidden();
    }

    public function test_reimbursement_needs_a_receipt_and_is_paid_by_finance(): void
    {
        $form = $this->form(['type' => 'reimbursement', 'document_type' => 'receipt', 'category' => 'other',
            'needed_by' => '2026-12-01', 'return_method' => 'cash']);
        $this->actingAs($this->person('operator'))->post('/requests', $form)->assertSessionHasErrors('documents');
        $this->assertSame('draft', PurchaseRequest::sole()->status);

        $r = $this->send($form + ['files' => [UploadedFile::fake()->image('receipt.png', 20, 20)], 'files_kind' => 'receipt']);
        foreach (['production', 'hr'] as $who) {
            $this->sign($r, $who);
        }
        $this->assertSame(['paid'], app(Requests::class)->moves($r, $this->person('finance')));
        $this->actingAs($this->person('logistics'))->post('/requests/'.$r->id.'/move', ['to' => 'paid'])->assertForbidden();
        $this->actingAs($this->person('finance'))->post('/requests/'.$r->id.'/move', ['to' => 'paid'])->assertSessionHasNoErrors();

        $this->actingAs($this->person('operator'))->get('/exports')->assertForbidden();
        $this->actingAs($this->person('finance'))->post('/exports')->assertSessionHasNoErrors();
        $batch = ExportBatch::sole();
        $this->assertSame($batch->id, $r->fresh()->export_batch_id);
        $this->actingAs($this->person('finance'))->get("/exports/{$batch->id}.xlsx")->assertOk();
        $this->actingAs($this->person('finance'))->get("/exports/{$batch->id}.zip")->assertOk();
        $this->actingAs($this->person('finance'))->get('/requests/'.$r->id.'/print.pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_disguised_file_is_refused_and_an_invoice_must_add_up(): void
    {
        $r = $this->send($this->form(['action' => 'save']));
        $this->actingAs($this->person('operator'))->post("/requests/{$r->id}/documents", [
            'kind' => 'quote', 'file' => UploadedFile::fake()->createWithContent('x.pdf', '<html><script>alert(1)</script>'),
        ])->assertSessionHasErrors('file');
        $this->actingAs($this->person('operator'))->post("/requests/{$r->id}/documents", [
            'kind' => 'invoice', 'net' => '100', 'vat' => '24', 'gross' => '130', 'file' => UploadedFile::fake()->image('i.jpg'),
        ])->assertSessionHasErrors('gross');
        $this->assertSame(0, $r->documents()->count());
    }

    public function test_the_department_is_filled_in_and_locked(): void
    {
        $operator = $this->person('operator');
        $select = '<select class="field" name="department_id"';
        $this->actingAs($operator)->get('/requests/new')->assertDontSee($select, false)
            ->assertSee('<input type="hidden" name="department_id" value="'.$this->department('production')->id.'">', false);
        // Locked on the screen, and not accepted from a doctored request either.
        $this->actingAs($operator)->post('/requests', $this->form(['department_id' => $this->department('logistics')->id]))
            ->assertSessionHasErrors('department_id');

        // Two departments: which manager signs has to be said, among their own only.
        $operator->departments()->attach($this->department('logistics'));
        $this->actingAs($operator)->get('/requests/new')->assertSee($select, false)
            ->assertDontSee('<option value="'.$this->department('it')->id.'"', false);
    }

    public function test_the_category_limit_asks_for_a_reason(): void
    {
        $form = $this->form(['category' => 'office']);
        $this->actingAs($this->person('operator'))->post('/requests', $form)->assertSessionHasErrors('over_limit_reason');
        $this->send($form + ['over_limit_reason' => 'Yearly order']);
    }

    public function test_every_page_renders_in_both_languages(): void
    {
        $r = $this->send($this->form());
        foreach (['el', 'en'] as $locale) {
            $admin = $this->person('admin');
            $admin->forceFill(['locale' => $locale])->save();
            foreach (['/', '/requests', '/requests/new', '/requests/new?type=reimbursement', '/requests/'.$r->id, '/profile', '/privacy',
                '/notifications', '/exports', '/admin', '/admin/forms', '/admin/forms/purchase', '/admin/forms/reimbursement', '/admin/lists', '/admin/users', '/admin/users/create', '/admin/departments', '/admin/settings',
                '/admin/audit', '/admin/users/import', '/admin/entra'] as $url) {
                $this->withSession(['locale' => $locale])->actingAs($admin)->get($url)->assertOk()->assertDontSee('ui.')->assertDontSee('admin.dashboard.');
            }
        }
        $this->actingAs($this->person('operator'))->get('/me/data')->assertOk();
    }

    /** The guest layout is dark, so text belongs on a card. Straight on the backdrop it cannot be read in the light theme. */
    public function test_the_privacy_page_is_readable(): void
    {
        $this->get('/privacy')->assertOk()->assertSeeInOrder(['<div class="card', '<h1', __('ui.privacy.title')], false);
    }
}
