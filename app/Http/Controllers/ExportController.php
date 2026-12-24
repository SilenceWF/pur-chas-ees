<?php

namespace App\Http\Controllers;

use App\Exports\Table;
use App\Models\ExportBatch;
use App\Models\PurchaseRequest;
use App\Services\Audit;
use App\Support\Catalog;
use App\Support\SystemCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/** For accounting: finished requests go out in numbered batches, each downloadable again. */
class ExportController extends Controller
{
    public function index()
    {
        return view('exports.index', [
            'ready' => $this->ready()->with(['requester', 'department'])->orderBy('finished_at')->get(),
            'batches' => ExportBatch::with('user')->latest('id')->paginate(20),
        ]);
    }

    public function store(Request $request)
    {
        $batch = DB::transaction(function () use ($request) {
            $ids = $this->ready()->lockForUpdate()->pluck('id');
            if ($ids->isEmpty()) {
                return null;
            }
            $batch = ExportBatch::create(['user_id' => $request->user()->id, 'requests_count' => $ids->count()]);
            PurchaseRequest::whereIn('id', $ids)->update(['export_batch_id' => $batch->id]);
            Audit::log('export.batch_created', $batch, ['requests' => $ids->count()]);

            return $batch;
        });

        return back()->with('status', $batch ? __('ui.export.created', ['n' => $batch->id]) : __('ui.export.nothing'));
    }

    public function excel(ExportBatch $batch, SystemCheck $system)
    {
        if ($missing = $system->missingFor('excel')) {
            return back()->withErrors(['export' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }
        $requests = $batch->requests()->with(['requester', 'department', 'lines', 'documents'])->get();
        $f = fn (string $k) => __('ui.request.fields.'.$k);
        $money = fn (?int $c) => $c === null ? null : $c / 100;

        $head = [];
        $extra = [];
        $lines = [];
        $documents = [];
        foreach ($requests as $r) {
            $category = Catalog::category($r->category);
            $head[] = [$r->number, __('ui.types.'.$r->type), __('ui.status.'.$r->status), $r->requester->name, $r->department?->label(),
                Catalog::categoryName($r->category), $category['code'] ?? '', $r->supplier, Catalog::paymentName($r->payment_method),
                Catalog::returnName($r->return_method),
                $r->approved_at ? local_dt($r->approved_at, 'd/m/Y') : '', $r->finished_at ? local_dt($r->finished_at, 'd/m/Y') : '',
                $money($r->total_net), $money($r->total_vat), $money($r->total_gross)];
            foreach ((array) $r->extra as $x) {
                $extra[] = [$r->number, loc($x['label']), loc($x['text'])];
            }
            foreach ($r->lines as $l) {
                $lines[] = [$r->number, $l->description, $l->product_code, $l->quantity / 1000, $money($l->unit_price),
                    $l->vat_rate === null ? null : $l->vat_rate / 100, $money($l->net), $money($l->vat), $money($l->gross)];
            }
            foreach ($r->documents as $d) {
                $documents[] = [$r->number, __('ui.documents.kinds.'.$d->kind), $d->doc_number, $d->doc_date?->format('d/m/Y'), $d->supplier_vat_number,
                    $money($d->net), $money($d->vat), $money($d->gross), $this->fileName($r, $d)];
            }
        }
        Audit::log('export.excel', $batch);
        $t = fn (string $k) => __('ui.request.totals.'.$k);

        return (new Table(__('ui.export.title')))
            ->sheet(__('ui.export.requests'), [$f('number'), $f('type'), $f('status'), $f('requester'), $f('department'), $f('category'),
                __('ui.export.account_code'), $f('supplier'), $f('payment_method'), $f('return_method'), __('ui.export.approved_on'), __('ui.export.finished_on'),
                $t('net'), $t('vat'), $t('gross')], $head)
            ->sheet(__('ui.export.lines'), [$f('number'), __('ui.lines.description'), __('ui.lines.code'), __('ui.lines.quantity'),
                __('ui.lines.unit_price'), __('ui.lines.vat_rate'), $t('net'), $t('vat'), $t('gross')], $lines)
            ->sheet(__('ui.documents.title'), [$f('number'), __('ui.documents.kind'), __('ui.documents.number'), __('ui.documents.date'),
                __('ui.documents.vat_number'), $t('net'), $t('vat'), $t('gross'), __('ui.documents.file')], $documents)
            ->sheet(__('ui.export.extra'), [$f('number'), __('ui.export.field'), __('ui.export.value')], $extra)
            ->download('export-'.$batch->id.'.xlsx');
    }

    public function zip(ExportBatch $batch, SystemCheck $system)
    {
        if ($missing = $system->missingFor('zip')) {
            return back()->withErrors(['export' => __('admin.system.missing', ['ext' => implode(', ', $missing)])]);
        }
        $path = tempnam(sys_get_temp_dir(), 'exp');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($batch->requests()->with('documents')->get() as $r) {
            foreach ($r->documents as $d) {
                if (Storage::disk('local')->exists($d->path)) {
                    $zip->addFile(Storage::disk('local')->path($d->path), $this->fileName($r, $d));
                }
            }
        }
        $zip->addFromString('batch.txt', 'Export '.$batch->id."\n");
        $zip->close();
        Audit::log('export.zip', $batch);

        return response()->download($path, 'export-'.$batch->id.'-documents.zip')->deleteFileAfterSend();
    }

    private function fileName(PurchaseRequest $r, $d): string
    {
        return preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $r->number).'_'.$d->kind.'_'.$d->id.'.'.pathinfo($d->path, PATHINFO_EXTENSION);
    }

    private function ready()
    {
        return PurchaseRequest::whereIn('status', ['closed', 'paid'])->whereNull('export_batch_id');
    }
}
