<?php

namespace App\Console\Commands;

use App\Models\PurchaseRequest;
use App\Notifications\RequestNotice;
use App\Services\Flow;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class RemindApprovers extends Command
{
    protected $signature = 'requests:remind';

    protected $description = 'Remind approvers of requests that have been waiting for more than a day';

    public function handle(Flow $flow): int
    {
        $count = 0;
        PurchaseRequest::where('status', 'in_approval')->where('step_started_at', '<=', now()->subDay())
            ->with(['requester', 'department'])->orderBy('id')->each(function (PurchaseRequest $r) use ($flow, &$count) {
                $people = $flow->approvers($r);
                if ($people->isNotEmpty()) {
                    rescue(fn () => Notification::send($people, new RequestNotice($r, 'reminder', $r->requester)));
                    $count++;
                }
            });
        $this->info("Reminded for $count requests.");

        return self::SUCCESS;
    }
}
