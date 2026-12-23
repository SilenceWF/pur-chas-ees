<?php

namespace Tests\Feature;

use App\Models\PurchaseRequest;
use App\Notifications\RequestNotice;
use App\Services\Flow;
use App\Services\Requests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReimbursementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        Storage::fake('local');
        Notification::fake();
    }

    private function claim(string $who = 'operator'): PurchaseRequest
    {
        $this->actingAs($this->person($who))->post('/requests', [
            'type' => 'reimbursement', 'document_type' => 'receipt', 'supplier' => 'Corner Shop', 'category' => 'other',
            'justification' => 'Cable.', 'needed_by' => '2026-12-01', 'return_method' => 'salary', 'action' => 'submit',
            'department_id' => $this->person($who)->departments()->value('departments.id'),
            'lines' => [['description' => 'Cable', 'quantity' => '1', 'unit_price' => '12,50']],
            'files' => [UploadedFile::fake()->image('receipt.jpg', 20, 20)], 'files_kind' => 'receipt',
        ])->assertSessionHasNoErrors();

        return PurchaseRequest::latest('id')->firstOrFail();
    }

    public function test_it_goes_to_the_manager_then_the_hr_manager_then_back_to_the_requester(): void
    {
        $r = $this->claim();
        $this->assertSame(['manager', 'hr'], array_column($r->steps, 'key'));
        $this->assertSame('salary', $r->return_method);

        $this->sign($r, 'production');
        foreach (['procurement', 'director'] as $who) {
            $this->assertFalse(app(Flow::class)->canDecide($r, $this->person($who)));
            $this->actingAs($this->person($who))->get('/requests/'.$r->id)->assertForbidden();
        }
        $this->sign($r, 'hr');

        $this->assertSame('approved', $r->status);
        Notification::assertSentTo($this->person('operator'), RequestNotice::class, fn ($n) => $n->what === 'approved_back');
        $this->actingAs($this->person('operator'))->get('/')->assertSee(__('ui.home.confirm'));
        $this->actingAs($this->person('operator'))->get('/requests/'.$r->id)->assertSee(__('ui.request.mark.confirmed'));
        $this->actingAs($this->person('operator'))->post('/requests/'.$r->id.'/move', ['to' => 'paid'])->assertSessionHasNoErrors();

        $this->assertSame('paid', $r->fresh()->status);
        $this->actingAs($this->person('operator'))->get('/requests/'.$r->id)->assertSee(__('ui.events.confirmed'));
        $this->actingAs($this->person('operator'))->get('/requests/'.$r->id.'/print.pdf')->assertOk();
    }

    public function test_the_hr_manager_marks_it_paid_too(): void
    {
        $r = $this->claim();
        $this->sign($r, 'production');
        $this->sign($r, 'hr');

        $this->assertSame([], app(Requests::class)->moves($r, $this->person('procurement')));
        $this->assertSame(['paid'], app(Requests::class)->moves($r, $this->person('hr')));
    }

    public function test_the_hr_managers_own_claim_goes_to_management(): void
    {
        $r = $this->claim('hr');

        $this->assertSame(['manager', 'hr', 'fallback'], array_column($r->steps, 'key'));
        $this->assertSame('fallback', $r->current_step);
        $this->sign($r, 'director');
        $this->assertSame('approved', $r->status);
    }
}
