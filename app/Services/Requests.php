<?php

namespace App\Services;

use App\Models\PurchaseRequest;
use App\Models\User;
use App\Notifications\RequestNotice;
use App\Support\Catalog;
use App\Support\Forms;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Every change of a request's state goes through here: it checks who may do it, records it in
 * the request's history and the audit trail, and tells the people concerned.
 */
class Requests
{
    /** @var array<int, array{0: iterable, 1: RequestNotice}> */
    private array $outbox = [];

    public function __construct(private Flow $flow, private Numbering $numbering) {}

    /** Create or change a draft. $lines are already parsed integers. */
    public function save(?PurchaseRequest $request, User $user, array $data, array $lines): PurchaseRequest
    {
        return DB::transaction(function () use ($request, $user, $data, $lines) {
            $request = $request ? $this->lock($request) : new PurchaseRequest(['requester_id' => $user->id, 'status' => 'draft']);
            abort_unless($request->requester_id === $user->id && $request->isEditable(), 403);

            $rows = [];
            foreach (array_values($lines) as $i => $line) {
                $vat = $data['document_type'] === 'invoice' ? (int) ($line['vat_rate'] ?? Catalog::vatRates()[0]) : null;
                $rows[] = [...$line, 'position' => $i, 'vat_rate' => $vat, ...Money::line($line['quantity'], $line['unit_price'], $vat)];
            }
            $request->fill($data + [
                'total_net' => array_sum(array_column($rows, 'net')),
                'total_vat' => $data['document_type'] === 'invoice' ? array_sum(array_column($rows, 'vat')) : null,
                'total_gross' => array_sum(array_column($rows, 'gross')),
            ])->save();
            $request->lines()->delete();
            $request->lines()->createMany($rows);

            return $request;
        });
    }

    public function submit(PurchaseRequest $request, User $user): void
    {
        $this->run($request, function (PurchaseRequest $r) use ($user) {
            abort_unless($r->requester_id === $user->id && $r->isEditable(), 403);
            $this->checkComplete($r);
            $r->round++;
            $r->steps = $this->flow->plan($r);
            $r->number ??= $this->numbering->next();
            $r->submitted_at = now();
            $r->approved_at = null;
            $r->finished_at = null;
            $r->status = 'in_approval';
            $this->record($r, 'submitted', $user);
            $this->advance($r, $user);
        });
    }

    /** $step and $round are what the approver saw, so a stale or repeated click changes nothing. */
    public function approve(PurchaseRequest $request, User $user, string $step, int $round, ?string $comment = null): void
    {
        $this->run($request, function (PurchaseRequest $r) use ($user, $step, $round, $comment) {
            $this->checkDecision($r, $user, $step, $round);
            $this->record($r, 'approved', $user, $comment, $r->current_step);
            $this->advance($r, $user);
        });
    }

    public function sendBack(PurchaseRequest $request, User $user, string $step, int $round, string $comment): void
    {
        $this->decideAgainst($request, $user, $step, $round, $comment, 'returned');
    }

    public function reject(PurchaseRequest $request, User $user, string $step, int $round, string $comment): void
    {
        $this->decideAgainst($request, $user, $step, $round, $comment, 'rejected');
    }

    private function decideAgainst(PurchaseRequest $request, User $user, string $step, int $round, string $comment, string $status): void
    {
        $this->run($request, function (PurchaseRequest $r) use ($user, $step, $round, $comment, $status) {
            $this->checkDecision($r, $user, $step, $round);
            $this->record($r, $status, $user, $comment, $r->current_step);
            $this->clearStep($r, $status);
            if ($status === 'rejected') {
                $r->finished_at = now();
            }
            $this->tell($this->followers($r, $user), new RequestNotice($r, $status, $user, $comment));
        });
    }

    public function withdraw(PurchaseRequest $request, User $user): void
    {
        $this->run($request, function (PurchaseRequest $r) use ($user) {
            abort_unless($r->requester_id === $user->id && $r->status === 'in_approval', 403);
            $this->record($r, 'withdrawn', $user);
            $this->clearStep($r, 'withdrawn');
            $this->tell($this->followers($r, $user), new RequestNotice($r, 'withdrawn', $user));
        });
    }

    public function cancel(PurchaseRequest $request, User $user, string $comment): void
    {
        $this->run($request, function (PurchaseRequest $r) use ($user, $comment) {
            abort_unless($this->canCancel($r, $user), 403);
            $this->record($r, 'cancelled', $user, $comment);
            $r->status = 'cancelled';
            $r->finished_at = now();
            $this->tell($this->followers($r, $user), new RequestNotice($r, 'cancelled', $user, $comment));
        });
    }

    /** ordered → received → closed for purchases, paid for reimbursements. */
    public function move(PurchaseRequest $request, User $user, string $to, ?string $comment = null): void
    {
        $this->run($request, function (PurchaseRequest $r) use ($user, $to, $comment) {
            abort_unless(in_array($to, $this->moves($r, $user), true), 403);
            if ($to === 'closed' && ! $r->documents()->whereIn('kind', ['invoice', 'receipt'])->exists()) {
                throw ValidationException::withMessages(['documents' => __('ui.request.invoice_needed')]);
            }
            $this->record($r, $to, $user, $comment);
            $r->status = $to;
            if (in_array($to, ['closed', 'paid'], true)) {
                $r->finished_at = now();
            }
            $this->tell($this->followers($r, $user), new RequestNotice($r, $to, $user, $comment));
        });
    }

    /** @return string[] the next states this person may set now */
    public function moves(PurchaseRequest $r, User $user): array
    {
        $finance = $user->isFinance() || $user->isAdmin();
        if ($r->type === 'reimbursement') {
            // It comes back to the requester, who confirms the money arrived; whoever pays may record it too.
            return $r->status === 'approved' && ($r->requester_id === $user->id || $this->isPayer($user) || $finance) ? ['paid'] : [];
        }
        $buyer = $this->isBuyer($user);

        return match ($r->status) {
            'approved' => $buyer ? ['ordered'] : [],
            'ordered' => $buyer || $r->requester_id === $user->id ? ['received'] : [],
            'received' => $buyer || $finance ? ['closed'] : [],
            default => [],
        };
    }

    public function canCancel(PurchaseRequest $r, User $user): bool
    {
        return in_array($r->status, ['approved', 'ordered'], true)
            && ($r->requester_id === $user->id || $user->isFinance()
                || ($r->type === 'purchase' ? $this->isBuyer($user) : $this->isPayer($user)));
    }

    /** Orders purchases. */
    public function isBuyer(User $user): bool
    {
        return $user->inDepartment(Flow::orderingDepartment());
    }

    /** Hands back the money of reimbursements: the manager of the payout department (HR). */
    public function isPayer(User $user): bool
    {
        return $user->departments()->where('departments.key', Flow::payoutDepartment())->wherePivot('is_lead', true)->exists();
    }

    /** What the content was when somebody signed it. */
    public function contentHash(PurchaseRequest $r): string
    {
        return hash('sha256', json_encode([
            $r->type, $r->requester_id, $r->department_id, $r->category, $r->supplier, $r->needed_by?->format('Y-m-d'),
            $r->justification, $r->payment_method, $r->return_method, $r->notes, $r->extra, $r->document_type, $r->total_gross,
            $r->lines()->get()->map(fn ($l) => [$l->description, $l->product_code, $l->quantity, $l->unit_price, $l->monthly_consumption, $l->vat_rate])->all(),
            $r->documents()->pluck('sha256')->all(),
        ], JSON_UNESCAPED_UNICODE));
    }

    private function checkComplete(PurchaseRequest $r): void
    {
        $errors = [];
        $definition = Forms::get($r->type);
        $fields = array_column($definition['fields'], null, 'key');
        $anyDepartment = $fields['department']['any'] ?? false;
        if (! $r->department_id || (! $anyDepartment && ! $r->requester->departments()->whereKey($r->department_id)->exists())) {
            $errors['department_id'] = __('ui.request.no_department');
        }
        if ($r->lines()->doesntExist() || $r->total_gross <= 0) {
            $errors['lines'] = __('ui.request.no_lines');
        }
        $custom = collect($r->extra)->keyBy('key');
        foreach ($fields as $key => $field) {
            if (! $field['enabled'] || ! $field['required'] || $key === 'department') {
                continue;
            }
            $missing = match (true) {
                ! $field['builtin'] => blank($custom[$key]['value'] ?? null),
                // Nothing to choose from: nothing to require.
                $key === 'category' => Catalog::choices(Catalog::categories()) && ! Catalog::category($r->category),
                $key === 'payment_method' => Catalog::choices(Catalog::paymentMethods()) && blank($r->payment_method),
                $key === 'return_method' => Catalog::choices(Catalog::returnMethods()) && blank($r->return_method),
                default => blank($r->{$key}),
            };
            if ($missing) {
                $errors[$field['builtin'] ? $key : 'extra.'.$key] = __('ui.request.required_field', ['field' => loc($field['label'])]);
            }
        }
        $category = Catalog::category($r->category);
        if (isset($category['limit']) && $r->total_gross > $category['limit'] && blank($r->over_limit_reason)) {
            $errors['over_limit_reason'] = __('ui.request.over_limit', ['limit' => Money::format($category['limit'])]);
        }
        if ($r->type === 'reimbursement' && $r->documents()->whereIn('kind', ['invoice', 'receipt'])->doesntExist()) {
            $errors['documents'] = __('ui.request.receipt_needed');
        }
        if ($r->type === 'purchase' && ! empty($category['quote_required']) && $r->documents()->where('kind', 'quote')->doesntExist()) {
            $errors['documents'] = __('ui.request.quote_needed');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function checkDecision(PurchaseRequest $r, User $user, string $step, int $round): void
    {
        if ($r->status !== 'in_approval' || $r->current_step !== $step || $r->round !== $round) {
            throw ValidationException::withMessages(['flow' => __('ui.request.moved_on')]);
        }
        abort_unless($this->flow->canDecide($r, $user), 403);
    }

    /** Go to the next step that somebody has to sign, or finish. */
    private function advance(PurchaseRequest $r, User $actor): void
    {
        $done = $r->events()->where('round', $r->round)->whereIn('action', ['approved', 'skipped'])->pluck('step_key')->all();
        foreach ($r->steps as $step) {
            if (in_array($step['key'], $done, true)) {
                continue;
            }
            if ($step['skipped']) {
                $this->record($r, 'skipped', null, null, $step['key']);

                continue;
            }
            $r->current_step = $step['key'];
            $r->current_approver = $step['approver'];
            $r->step_started_at = now();
            $r->save();
            // Status flows back to the requester and whoever signed before; the next signer is asked.
            if ($done) {
                $this->tell($this->followers($r, $actor), new RequestNotice($r, 'step_approved', $actor));
            }
            $this->tell($this->flow->approvers($r), new RequestNotice($r, 'waiting', $r->requester));

            return;
        }
        $this->clearStep($r, 'approved');
        $r->approved_at = now();
        $followers = collect($this->followers($r, $actor));
        $purchase = $r->type === 'purchase';
        $this->tell($followers->where('id', '!=', $r->requester_id), new RequestNotice($r, 'approved', $actor));
        // A reimbursement comes back to the requester, who confirms when the money arrives.
        $this->tell($followers->where('id', $r->requester_id), new RequestNotice($r, $purchase ? 'approved' : 'approved_back', $actor));
        $next = $purchase
            ? User::where('is_active', true)->whereHas('departments', fn ($d) => $d->where('key', Flow::orderingDepartment()))->get()
            : User::where('is_active', true)->where(fn ($q) => $q->where('role', 'finance')
                ->orWhereHas('departments', fn ($d) => $d->where('key', Flow::payoutDepartment())->where('department_user.is_lead', true)))->get();
        $this->tell($next->whereNotIn('id', [$actor->id, $r->requester_id]), new RequestNotice($r, $purchase ? 'to_order' : 'to_pay', $actor));
    }

    private function clearStep(PurchaseRequest $r, string $status): void
    {
        $r->status = $status;
        $r->current_step = $r->current_approver = $r->step_started_at = null;
    }

    /** The requester and everyone who signed this round, most recent signer first, without the actor. */
    private function followers(PurchaseRequest $r, User $actor): iterable
    {
        $signers = $r->events()->where('round', $r->round)->where('action', 'approved')->reorder('id', 'desc')->pluck('user_id');

        return User::where('is_active', true)->findMany($signers->push($r->requester_id)->unique())->where('id', '!=', $actor->id);
    }

    private function record(PurchaseRequest $r, string $action, ?User $user, ?string $comment = null, ?string $step = null): void
    {
        $r->save();
        $r->events()->create([
            'user_id' => $user?->id, 'round' => $r->round, 'action' => $action, 'step_key' => $step,
            'comment' => filled($comment) ? $comment : null,
            'content_hash' => in_array($action, ['submitted', 'approved'], true) ? $this->contentHash($r) : null,
        ]);
        Audit::log('request.'.$action, $r, array_filter(['number' => $r->number, 'round' => $r->round, 'step' => $step]), $user);
    }

    private function tell(iterable $people, RequestNotice $notice): void
    {
        $this->outbox[] = [collect($people)->values(), $notice];
    }

    private function lock(PurchaseRequest $request): PurchaseRequest
    {
        return PurchaseRequest::query()->lockForUpdate()->findOrFail($request->id);
    }

    /** Run one change on a locked row; notifications go out only once it is committed. */
    private function run(PurchaseRequest $request, callable $change): void
    {
        $this->outbox = [];
        DB::transaction(function () use ($request, $change) {
            $locked = $this->lock($request);
            $change($locked);
            $locked->save();
        });
        foreach ($this->outbox as [$people, $notice]) {
            if ($people->isNotEmpty()) {
                // A mail server problem must not undo or hide an approval.
                rescue(fn () => Notification::send($people, $notice));
            }
        }
        $request->refresh();
    }
}
