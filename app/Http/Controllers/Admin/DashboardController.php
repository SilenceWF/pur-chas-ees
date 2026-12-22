<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\PurchaseRequest;
use App\Models\User;

/** Overview for admins and auditors, and the departments that nobody can sign for. */
class DashboardController extends Controller
{
    public function index()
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
            'gaps' => $this->gaps($departments),
        ]);
    }

    /** Missing managers or empty Procurement / Management departments block submissions. */
    private function gaps($departments): array
    {
        $gaps = [];
        foreach ((array) setting('flow.steps', []) as $step) {
            if (str_starts_with($step['approver'], 'department:')) {
                $d = $departments->firstWhere('key', substr($step['approver'], 11));
                if (! $d || $d->users->isEmpty()) {
                    $gaps[] = __('admin.dashboard.empty_step', ['step' => loc($step['name'])]);
                }

                continue;
            }
            $without = $departments->filter(fn ($d) => $d->users->isNotEmpty() && $d->users->where('pivot.is_lead', true)->isEmpty());
            foreach ($without as $d) {
                $gaps[] = __('admin.dashboard.no_manager', ['department' => $d->label()]);
            }
        }

        return $gaps;
    }
}
