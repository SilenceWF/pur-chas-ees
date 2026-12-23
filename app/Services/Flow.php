<?php

namespace App\Services;

use App\Models\Department;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Support\Forms;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who signs a request. Each kind of request has its own steps (Admin → Forms, or flow.yaml).
 * Nobody signs their own.
 *
 * An approver is "department_lead" (the requester's own manager), "lead:<key>" (the manager of
 * that department) or "department:<key>" (any one member of it).
 */
class Flow
{
    public const MANAGER = ['key' => 'manager', 'name' => ['el' => 'Προϊστάμενος Τμήματος', 'en' => 'Department manager'], 'approver' => 'department_lead'];

    public const DEFAULTS = [
        'purchase' => [
            self::MANAGER,
            ['key' => 'procurement', 'name' => ['el' => 'Προμήθειες', 'en' => 'Procurement'], 'approver' => 'department:procurement'],
            ['key' => 'management', 'name' => ['el' => 'Διοίκηση', 'en' => 'Management'], 'approver' => 'department:management'],
        ],
        'reimbursement' => [
            self::MANAGER,
            ['key' => 'hr', 'name' => ['el' => 'Διευθυντής HR', 'en' => 'HR Manager'], 'approver' => 'lead:hr'],
        ],
    ];

    /** Signs when the requester is the only possible signer of every step. */
    public const FALLBACK = 'department:management';

    public function steps(string $type): array
    {
        // "flow.steps" is how the first version stored the purchase chain.
        $stored = setting('flow.'.$type) ?? ($type === 'purchase' ? setting('flow.steps') : null);

        return (array) ($stored ?: self::DEFAULTS[$type]);
    }

    /** Purchases: who orders. Reimbursements: whose manager hands the money back. */
    public static function orderingDepartment(): string
    {
        return (string) setting('flow.ordering_department', 'procurement');
    }

    public static function payoutDepartment(): string
    {
        return (string) setting('flow.payout_department', 'hr');
    }

    /**
     * The steps this request goes through, frozen when it is submitted. A step whose only
     * approver is the requester is marked skipped; a step with nobody at all stops the submission.
     */
    public function plan(PurchaseRequest $request): array
    {
        $plan = [];
        foreach ($this->steps($request->type) as $step) {
            if (! empty($step['categories']) && ! in_array($request->category, $step['categories'], true)) {
                continue;
            }
            if (isset($step['min_amount']) && $request->total_gross < $step['min_amount']) {
                continue;
            }
            // "My manager" is settled now: the request may be for another department, the signer is not.
            if ($step['approver'] === 'department_lead') {
                $own = $this->signingDepartment($request)
                    ?? throw ValidationException::withMessages(['flow' => __('ui.request.no_department')]);
                $step['approver'] = 'lead:'.$own->key;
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
            $fallback = (string) setting('flow.fallback', self::FALLBACK);
            if ($this->holders($fallback, $request)->where('id', '!=', $request->requester_id)->isEmpty()) {
                throw ValidationException::withMessages(['flow' => __('ui.request.nobody_else')]);
            }
            $plan[] = ['key' => 'fallback', 'name' => self::DEFAULTS['purchase'][2]['name'], 'approver' => $fallback, 'skipped' => false];
        }

        return $plan;
    }

    /**
     * Whose manager signs: one of the requester's own departments, whichever one the request is
     * for. The chosen one if they belong to it, else their first.
     */
    private function signingDepartment(PurchaseRequest $request): ?Department
    {
        $own = $request->requester->departments()->get();

        return $own->firstWhere('id', $request->department_id) ?? $own->first();
    }

    /** The people a step names, requester included. */
    private function holders(string $approver, PurchaseRequest $request): Collection
    {
        [$kind, $key] = array_pad(explode(':', $approver, 2), 2, null);
        $department = $kind === 'department_lead' ? $this->signingDepartment($request) : Department::where('key', $key)->first();
        if (! $department) {
            return collect();
        }

        $people = $department->users()->where('is_active', true);
        if ($kind !== 'department') {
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

    /**
     * Check and tidy a chain typed in the editor or read from a pack.
     *
     * @param  string[]  $departments  keys that exist
     * @return array{0: array, 1: string[]} the steps and what is wrong with them
     */
    public static function normalise(array $input, array $departments): array
    {
        $steps = [];
        $errors = [];
        foreach (array_values($input) as $i => $s) {
            $s = (array) $s;
            $n = $i + 1;
            $key = (string) ($s['key'] ?? '') ?: 's_'.bin2hex(random_bytes(3));
            $name = Forms::texts($s['name'] ?? [], 80);
            if (! $name || isset($steps[$key]) || $key === 'fallback' || ! preg_match('/^[a-z0-9_-]{1,40}$/', $key)) {
                $errors[] = __('admin.forms.errors.step_name', ['n' => $n]);

                continue;
            }
            $approver = (string) ($s['approver'] ?? '');
            if (! self::validApprover($approver, $departments)) {
                $errors[] = __('admin.forms.errors.approver', ['n' => $n, 'approver' => $approver]);
            }
            $step = ['key' => $key, 'name' => $name, 'approver' => $approver];
            if (! empty($s['categories'])) {
                $step['categories'] = array_values((array) $s['categories']);
            }
            if (filled($s['min_amount'] ?? null)) {
                $amount = Money::parse($s['min_amount'], 2, is_string($s['min_amount']) ? null : 'en');
                if ($amount === null) {
                    $errors[] = __('admin.forms.errors.amount', ['n' => $n]);
                }
                $step['min_amount'] = $amount;
            }
            $steps[$key] = $step;
        }
        if (! $steps && ! $errors) {
            $errors[] = __('admin.forms.errors.no_steps');
        }

        return [array_values($steps), $errors];
    }

    public static function validApprover(string $approver, array $departments): bool
    {
        [$kind, $key] = array_pad(explode(':', $approver, 2), 2, null);

        return $approver === 'department_lead' || (in_array($kind, ['lead', 'department'], true) && in_array($key, $departments, true));
    }
}
