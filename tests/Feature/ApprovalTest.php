<?php

namespace Tests\Feature;

use App\Models\PurchaseRequest;
use App\Notifications\RequestNotice;
use App\Services\Flow;
use App\Services\Requests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        Notification::fake();
    }

    private function submitted(string $who = 'operator'): PurchaseRequest
    {
        $r = $this->draft($who);
        app(Requests::class)->submit($r, $this->person($who));

        return $r;
    }

    private function assertTold(string $who, string $what): void
    {
        Notification::assertSentTo($this->person($who), RequestNotice::class, fn ($n) => $n->what === $what);
    }

    public function test_manager_then_procurement_then_management_and_status_flows_back(): void
    {
        $r = $this->submitted();
        $this->assertSame(['manager', 'procurement', 'management'], array_column($r->steps, 'key'));
        $this->assertSame(now('Europe/Athens')->year.'-001', $r->number);
        $this->assertSame('manager', $r->current_step);
        $this->assertTold('production', 'waiting');

        $this->sign($r, 'production');
        $this->assertSame('procurement', $r->current_step);
        $this->assertTold('operator', 'step_approved');
        $this->assertTold('procurement', 'waiting');

        $this->sign($r, 'procurement');
        $this->assertSame('management', $r->current_step);
        $this->assertTold('production', 'step_approved');

        $this->sign($r, 'director');
        $this->assertSame('approved', $r->status);
        foreach (['operator', 'production', 'procurement'] as $who) {
            $this->assertTold($who, 'approved');
        }
        $this->assertTold('procurement', 'to_order');
        $this->assertCount(3, $r->fresh()->signatures());
    }

    public function test_only_the_current_approver_signs_and_a_stale_click_does_nothing(): void
    {
        $r = $this->submitted();
        foreach (['procurement', 'director', 'admin', 'operator'] as $who) {
            try {
                $this->sign($r, $who);
                $this->fail("$who must not sign the manager step");
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $this->sign($r, 'production');

        $this->expectException(ValidationException::class);
        app(Requests::class)->approve($r, $this->person('production'), 'manager', 1);
    }

    public function test_the_requesters_own_manager_signs_whichever_department_is_chosen(): void
    {
        $r = $this->draft(data: ['department_id' => $this->department('logistics')->id]);
        app(Requests::class)->submit($r, $this->person('operator'));

        $this->assertSame('lead:production', $r->current_approver);
        $this->assertSame($this->department('logistics')->id, $r->department_id);
        $this->assertFalse(app(Flow::class)->canDecide($r, $this->person('logistics')));
        // It is on the list of the manager who has to sign, not only reachable by its address.
        $this->actingAs($this->person('production'))->get('/')->assertSee($r->number);
        $this->sign($r, 'production');
        $this->assertSame('procurement', $r->current_step);
    }

    public function test_nobody_signs_their_own_request(): void
    {
        $r = $this->submitted('production');

        $this->assertSame('procurement', $r->current_step);
        $this->assertSame('skipped', $r->fresh()->signatures()['manager']->action);
        $this->assertFalse(app(Flow::class)->canDecide($r, $this->person('production')));
    }

    public function test_a_department_without_a_manager_cannot_submit(): void
    {
        $this->department('production')->users()->updateExistingPivot($this->person('production')->id, ['is_lead' => false]);

        $this->expectException(ValidationException::class);
        $this->submitted();
    }

    public function test_returned_requests_start_over_and_keep_their_number(): void
    {
        $r = $this->submitted();
        $number = $r->number;
        $this->sign($r, 'production');
        app(Requests::class)->sendBack($r, $this->person('procurement'), 'procurement', 1, 'Get a second price.');

        $this->assertSame('returned', $r->status);
        $this->assertTold('operator', 'returned');
        $this->assertTold('production', 'returned');

        app(Requests::class)->submit($r, $this->person('operator'));
        $this->assertSame([2, 'manager', $number], [$r->round, $r->current_step, $r->number]);
        $this->assertSame([], $r->fresh()->signatures());
    }

    public function test_a_substitute_signs_while_the_approver_is_away(): void
    {
        $this->actingAs($this->person('production'))
            ->put('/profile/substitute', ['substitute_id' => $this->person('logistics')->id, 'substitute_until' => now()->addWeek()->toDateString()])
            ->assertSessionHasNoErrors();
        $r = $this->submitted();

        $this->actingAs($this->person('logistics'))->get('/requests/'.$r->id)->assertOk()->assertSee(__('ui.request.approve'));
        $this->sign($r, 'logistics');
        $this->assertSame('procurement', $r->current_step);
    }

    public function test_ordered_received_closed_needs_the_invoice(): void
    {
        $r = $this->submitted();
        foreach (['production', 'procurement', 'director'] as $who) {
            $this->sign($r, $who);
        }
        $requests = app(Requests::class);
        $this->assertSame([], $requests->moves($r, $this->person('operator')));
        $requests->move($r, $this->person('procurement'), 'ordered');
        $requests->move($r, $this->person('operator'), 'received');

        $this->expectException(ValidationException::class);
        $requests->move($r, $this->person('procurement'), 'closed');
    }
}
