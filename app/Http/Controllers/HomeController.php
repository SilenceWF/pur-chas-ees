<?php

namespace App\Http\Controllers;

use App\Models\PurchaseRequest;
use App\Services\Flow;
use App\Services\Requests;
use Illuminate\Http\Request;

/** What waits for me first, then my own requests and where each one is. */
class HomeController extends Controller
{
    public function home(Request $request, Flow $flow, Requests $requests)
    {
        $user = $request->user();
        $with = ['requester', 'department'];

        $waiting = PurchaseRequest::query()->visibleTo($user)->where('status', 'in_approval')->with($with)
            ->orderBy('step_started_at')->get()->filter(fn ($r) => $flow->canDecide($r, $user));

        $todo = collect();
        if ($requests->isBuyer($user)) {
            $todo = PurchaseRequest::where('type', 'purchase')->whereIn('status', ['approved', 'ordered', 'received'])->with($with)->orderBy('approved_at')->get();
        }
        if ($user->isFinance() || $requests->isPayer($user)) {
            $todo = $todo->concat(PurchaseRequest::with($with)->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('type', 'reimbursement')->where('status', 'approved')->where('requester_id', '!=', $user->id))
                ->when($user->isFinance(), fn ($q) => $q->orWhere(fn ($q) => $q->where('type', 'purchase')->where('status', 'received'))))
                ->orderBy('approved_at')->get())->unique('id');
        }
        // Signed all the way and back with me: waiting for me to say the money arrived.
        $confirm = PurchaseRequest::where('requester_id', $user->id)->where('type', 'reimbursement')->where('status', 'approved')
            ->with($with)->orderBy('approved_at')->get();

        return view('home', [
            'waiting' => $waiting,
            'confirm' => $confirm,
            'hasDepartment' => $user->departments()->exists(),
            'chains' => ['purchase' => $flow->steps('purchase'), 'reimbursement' => $flow->steps('reimbursement')],
            'todo' => $todo,
            'mine' => PurchaseRequest::where('requester_id', $user->id)->with($with)->latest('updated_at')->limit(15)->get(),
        ]);
    }
}
