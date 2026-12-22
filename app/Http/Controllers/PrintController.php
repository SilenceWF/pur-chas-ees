<?php

namespace App\Http\Controllers;

use App\Models\PurchaseRequest;
use App\Services\Audit;
use App\Services\Flow;
use App\Support\Logo;
use App\Support\SystemCheck;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** The request as the paper form: letterhead, fields, lines and the signature places. */
class PrintController extends Controller
{
    public function pdf(Request $request, PurchaseRequest $purchase, Flow $flow, SystemCheck $system)
    {
        abort_unless(PurchaseRequest::query()->visibleTo($request->user())->whereKey($purchase->id)->exists()
            || $flow->canDecide($purchase, $request->user()), 403);
        if ($missing = $system->missingFor('pdf')) {
            return back()->withErrors(['pdf' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }
        $purchase->load(['requester', 'department', 'lines', 'events.user']);
        Audit::log('request.printed', $purchase);

        return Pdf::loadView('pdf.request', ['r' => $purchase, 'logo' => $this->logo()])->setPaper('a4')
            ->download(preg_replace('/[^A-Za-z0-9_-]+/', '-', $purchase->number ?: 'draft-'.$purchase->id).'.pdf');
    }

    private function logo(): ?string
    {
        $path = app(Logo::class)->path();

        return $path ? 'data:'.(str_ends_with($path, '.svg') ? 'image/svg+xml' : mime_content_type($path)).';base64,'.base64_encode((string) file_get_contents($path)) : null;
    }
}
