<?php

namespace App\Services;

use App\Models\PurchaseRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Retention periods (changeable in the pack, "retention:") and the deletion that enforces them.
 * The company's accountant and DPO decide the periods; these are only starting points.
 */
class Privacy
{
    public const DEFAULTS = [
        'draft_days' => 90,          // never submitted
        'rejected_months' => 12,     // rejected, withdrawn, returned and left, cancelled
        'accounting_years' => 6,     // approved and bought or paid, after the end of the year
        'notification_days' => 90,
        'leaver_months' => 12,
    ];

    public function periods(): array
    {
        return array_merge(self::DEFAULTS, (array) setting('retention', []));
    }

    public function prune(): array
    {
        $p = $this->periods();
        $yearStart = now()->startOfYear()->subYears($p['accounting_years']);
        $counts = [
            'drafts' => $this->delete(PurchaseRequest::where('status', 'draft')->where('updated_at', '<', now()->subDays($p['draft_days']))),
            'refused' => $this->delete(PurchaseRequest::whereIn('status', ['rejected', 'withdrawn', 'returned', 'cancelled'])
                ->where('updated_at', '<', now()->subMonths($p['rejected_months']))),
            'records' => $this->delete(PurchaseRequest::whereIn('status', ['closed', 'paid'])->where('finished_at', '<', $yearStart)),
            'notifications' => DB::table('notifications')->where('created_at', '<', now()->subDays($p['notification_days']))->delete(),
            'people' => $this->anonymiseLeavers($p['leaver_months']),
        ];
        if (array_sum($counts)) {
            Audit::log('privacy.pruned', null, $counts);
        }

        return $counts;
    }

    private function delete($query): int
    {
        $count = 0;
        foreach ($query->get() as $request) {
            Storage::disk('local')->deleteDirectory('documents/'.$request->id);
            $request->delete();
            $count++;
        }

        return $count;
    }

    /** A name stays for as long as a record that must be kept points at it. */
    private function anonymiseLeavers(int $months): int
    {
        if ($months <= 0) {
            return 0;
        }
        $count = 0;
        $leavers = User::where('is_active', false)->whereNull('anonymised_at')->where('role', '!=', 'admin')
            ->where('deactivated_at', '<', now()->subMonths($months))->get();
        foreach ($leavers as $user) {
            if (PurchaseRequest::where('requester_id', $user->id)->exists()
                || DB::table('request_events')->where('user_id', $user->id)->exists()
                || DB::table('documents')->where('user_id', $user->id)->exists()) {
                continue;
            }
            $user->departments()->detach();
            $user->notifications()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->forceFill([
                'name' => 'Former employee '.$user->id, 'email' => null, 'microsoft_id' => null, 'job_title' => null,
                'password' => null, 'locale' => null, 'theme' => null, 'remember_token' => null, 'substitute_id' => null,
                'anonymised_at' => now(),
            ])->save();
            $count++;
        }

        return $count;
    }

    /** Everything about one person, for /me/data (GDPR articles 15 and 20). */
    public function export(User $user): array
    {
        return [
            'exported_at' => now()->toIso8601String(),
            'account' => $user->only(['name', 'email', 'job_title', 'role', 'locale', 'theme', 'is_active', 'created_at', 'last_login_at']),
            'departments' => $user->departments()->get()->map(fn ($d) => ['name' => $d->label(), 'manager' => (bool) $d->pivot->is_lead])->all(),
            'requests' => PurchaseRequest::where('requester_id', $user->id)->with(['lines', 'documents'])->get()->map(fn ($r) => [
                ...$r->only(['number', 'type', 'status', 'supplier', 'justification', 'notes', 'return_method', 'extra', 'total_gross', 'created_at']),
                'lines' => $r->lines->map->only(['description', 'product_code', 'quantity', 'unit_price'])->all(),
                'documents' => $r->documents->map->only(['original_name', 'kind', 'created_at'])->all(),
            ])->all(),
            'actions_on_requests' => DB::table('request_events')->where('user_id', $user->id)
                ->get(['purchase_request_id', 'action', 'comment', 'created_at'])->all(),
            'notifications' => $user->notifications()->get()->map(fn ($n) => ['at' => $n->created_at, 'data' => $n->data])->all(),
        ];
    }
}
