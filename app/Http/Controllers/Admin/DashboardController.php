<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Flow;

/** Overview for admins and auditors, and the departments that nobody can sign for. */
class DashboardController extends Controller
{
    public function index(Flow $flow)
    {
        $yearStart = today_local()->startOfYear();
        $departments = Department::orderBy('sort_order')->with(['users' => fn ($u) => $u->where('is_active', true)])->get();
        $spend = PurchaseRequest::whereIn('status', ['approved', 'ordered', 'received', 'closed', 'paid'])->where('approved_at', '>=', $yearStart)
            ->groupBy('department_id')->selectRaw('department_id, count(*) as n, sum(total_gross) as total')->get()->keyBy('department_id');

        return view('admin.dashboard', [
            'departments' => $departments,
            'spend' => $spend,
            'byStatus' => PurchaseRequest::groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status'),
            'people' => User::where('is_active', true)->count(),
            'gaps' => $this->gaps($departments, $flow),
        ]);
    }

    /** Missing managers or empty departments block submissions. */
    private function gaps($departments, Flow $flow): array
    {
        $gaps = [];
        foreach (PurchaseRequest::TYPES as $type) {
            foreach ($flow->steps($type) as $step) {
                [$kind, $key] = array_pad(explode(':', $step['approver'], 2), 2, null);
                if ($kind === 'department_lead') {
                    foreach ($departments->filter(fn ($d) => $d->users->isNotEmpty() && $d->users->where('pivot.is_lead', true)->isEmpty()) as $d) {
                        $gaps[] = __('admin.dashboard.no_manager', ['department' => $d->label()]);
                    }

                    continue;
                }
                $d = $departments->firstWhere('key', $key);
                $people = $d ? ($kind === 'lead' ? $d->users->where('pivot.is_lead', true) : $d->users) : collect();
                if ($people->isEmpty()) {
                    $gaps[] = __($kind === 'lead' ? 'admin.dashboard.no_lead_step' : 'admin.dashboard.empty_step',
                        ['step' => loc($step['name']), 'department' => $d?->label() ?? $key]);
                }
            }
        }

        return array_values(array_unique($gaps));
    }
}
