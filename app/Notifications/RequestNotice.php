<?php

namespace App\Notifications;

use App\Models\PurchaseRequest;
use App\Models\User;
use App\Support\Money;

/**
 * Everything said about a request. $kind: waiting, reminder, step_approved, approved, returned,
 * rejected, withdrawn, cancelled, to_order, to_pay, ordered, received, closed, paid.
 */
class RequestNotice extends AppNotification
{
    public function __construct(public PurchaseRequest $request, public string $what, public User $actor, public ?string $comment = null)
    {
        parent::__construct();
    }

    protected function kind(): string
    {
        return $this->what;
    }

    protected function params(): array
    {
        return ['code' => $this->request->code(), 'actor' => $this->actor->name, 'supplier' => $this->request->supplier];
    }

    protected function url(): string
    {
        return route('requests.show', $this->request);
    }

    protected function details(): ?string
    {
        return $this->comment;
    }

    protected function mail(object $notifiable): array
    {
        $r = $this->request;

        return [
            'label' => __('ui.mail.labels.'.$this->what),
            'title' => __('ui.notifications.'.$this->what, $this->params()),
            'code' => $r->code(),
            'facts' => [
                $this->fact(__('ui.request.fields.number'), $r->code(), true),
                $this->fact(__('ui.request.fields.requester'), $r->requester->name),
                $this->fact(__('ui.request.fields.department'), $r->department?->label()),
                $this->fact(__('ui.request.fields.supplier'), $r->supplier),
                $this->fact(__('ui.request.totals.gross'), Money::format($r->total_gross), true),
                $this->fact(__('ui.request.fields.status'), __('ui.status.'.$r->status)),
            ],
            'button' => __('ui.mail.open_request'),
        ];
    }
}
