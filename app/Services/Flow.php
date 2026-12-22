<?php

namespace App\Services;

use App\Models\Department;
use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who signs a request. The steps come from the company pack (flow.yaml); the default is the
 * requester's department manager, then Procurement, then Management. Nobody signs their own.
 */
class Flow
{
    public const DEFAULT = [
        ['key' => 'manager', 'name' => ['el' => 'Προϊστάμενος Τμήματος', 'en' => 'Department manager'], 'approver' => 'department_lead'],
        ['key' => 'procurement', 'name' => ['el' => 'Προμήθειες', 'en' => 'Procurement'], 'approver' => 'department:procurement'],
        ['key' => 'management', 'name' => ['el' => 'Διοίκηση', 'en' => 'Management'], 'approver' => 'department:management'],
    ];

    public function steps(): array
    {
        return (array) setting('flow.steps', self::DEFAULT);
    }

    /**
     * The steps this request goes through, frozen when it is submitted. A step whose only
     * approver is the requester is marked skipped; a step with nobody at all stops the submission.
     */
    public function plan(PurchaseRequest $request): array
    {
        $plan = [];
        foreach ($this->steps() as $step) {
            if (! empty($step['types']) && ! in_array($request->type, $step['types'], true)) {
                continue;
            }
            if (! empty($step['categories']) && ! in_array($request->category, $step['categories'], true)) {
                continue;
            }
            if (isset($step['min_amount']) && $request->total_gross < $step['min_amount']) {
                continue;
            }
            $people = $this->holders($step['approver'], $request);
            if ($people->isEmpty()) {
                throw ValidationException::withMessages(['flow' => __('ui.request.no_approver', ['step' => loc($step['name'])])]);
            }
            $plan[] = [
                'key' => $step['key'], 'name' => $step['name'], 'approver' => $step['approver'],
                'skipped' => $people->where('id', '!=', $request->requester_id)->isEmpty(),
            ];
        }
        if (! collect($plan)->contains('skipped', false)) {
            throw ValidationException::withMessages(['flow' => __('ui.request.nobody_else')]);
        }

        return $plan;
    }

    /** The people a step names, requester included. */
    private function holders(string $approver, PurchaseRequest $request): Collection
    {
        $department = $approver === 'department_lead'
            ? $request->department
            : Department::where('key', substr($approver, strlen('department:')))->first();
        if (! $department) {
            return collect();
        }

        $people = $department->users()->where('is_active', true);
        if ($approver === 'department_lead') {
            $people->wherePivot('is_lead', true);
        }

        return $people->get();
    }

    /** Who may sign the current step now: the holders and their substitutes, never the requester. */
    public function approvers(PurchaseRequest $request): Collection
    {
        if ($request->status !== 'in_approval' || ! $request->current_approver) {
            return collect();
        }
        $holders = $this->holders($request->current_approver, $request)->where('id', '!=', $request->requester_id);
        $substitutes = User::where('is_active', true)->findMany(
            $holders->filter(fn (User $u) => $u->substitute_id && $u->substitute_until?->gte(today_local()->toDateString()))->pluck('substitute_id')
        );

        return $holders->concat($substitutes)->where('id', '!=', $request->requester_id)->unique('id')->values();
    }

    public function canDecide(PurchaseRequest $request, User $user): bool
    {
        return $this->approvers($request)->contains('id', $user->id);
    }
}
