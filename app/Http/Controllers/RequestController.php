<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Document;
use App\Models\PurchaseRequest;
use App\Services\Audit;
use App\Services\Documents;
use App\Services\Flow;
use App\Services\Requests;
use App\Support\Catalog;
use App\Support\Forms;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RequestController extends Controller
{
    public function __construct(private Requests $requests, private Documents $documents, private Flow $flow) {}

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');
        $type = $request->query('type');

        return view('requests.index', [
            'q' => $q,
            'requests' => PurchaseRequest::query()->visibleTo($request->user())->with(['requester', 'department'])
                ->when($q !== '', fn ($x) => $x->where(fn ($x) => $x->where('number', 'like', "%$q%")->orWhere('supplier', 'like', "%$q%")
                    ->orWhereHas('requester', fn ($u) => $u->where('name', 'like', "%$q%"))))
                ->when(in_array($status, PurchaseRequest::STATUSES, true), fn ($x) => $x->where('status', $status))
                ->when(in_array($type, PurchaseRequest::TYPES, true), fn ($x) => $x->where('type', $type))
                ->latest('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function create(Request $request)
    {
        $type = $request->query('type') === 'reimbursement' ? 'reimbursement' : 'purchase';

        return $this->form($request, new PurchaseRequest([
            'type' => $type,
            'document_type' => $type === 'reimbursement' ? 'receipt' : 'invoice',
            'department_id' => $request->user()->departments()->value('departments.id'),
        ]));
    }

    public function edit(Request $request, PurchaseRequest $purchase)
    {
        abort_unless($purchase->requester_id === $request->user()->id && $purchase->isEditable(), 403);

        return $this->form($request, $purchase);
    }

    public function store(Request $request)
    {
        return $this->persist($request, null);
    }

    public function update(Request $request, PurchaseRequest $purchase)
    {
        return $this->persist($request, $purchase);
    }

    public function show(Request $request, PurchaseRequest $purchase)
    {
        $this->authorizeView($request, $purchase);
        $user = $request->user();
        $purchase->load(['requester', 'department', 'lines', 'events.user', 'documents.user']);

        return view('requests.show', [
            'r' => $purchase,
            'mine' => $purchase->requester_id === $user->id,
            'canDecide' => $this->flow->canDecide($purchase, $user),
            'approvers' => $this->flow->approvers($purchase),
            'moves' => $this->requests->moves($purchase, $user),
            'canCancel' => $this->requests->canCancel($purchase, $user),
            'canAttach' => $this->canAttach($purchase, $user),
            'duplicates' => $purchase->documents->mapWithKeys(fn (Document $d) => [$d->id => $this->documents->duplicates($d)]),
        ]);
    }

    public function destroy(Request $request, PurchaseRequest $purchase)
    {
        // Only a request that was never submitted can disappear; a numbered one stays on record.
        abort_unless($purchase->requester_id === $request->user()->id && $purchase->status === 'draft' && ! $purchase->number, 403);
        Audit::log('request.deleted', $purchase);
        $purchase->documents->each->delete();
        $purchase->delete();

        return redirect()->route('home')->with('status', __('ui.request.deleted'));
    }

    public function submit(Request $request, PurchaseRequest $purchase)
    {
        $this->requests->submit($purchase, $request->user());

        return redirect()->route('requests.show', $purchase)->with('status', __('ui.request.sent', ['code' => $purchase->code()]));
    }

    public function decide(Request $request, PurchaseRequest $purchase)
    {
        $data = $request->validate([
            'decision' => 'required|in:approve,return,reject',
            'step' => 'required|string',
            'round' => 'required|integer',
            'comment' => 'nullable|string|max:2000|required_unless:decision,approve',
        ]);
        $method = ['approve' => 'approve', 'return' => 'sendBack', 'reject' => 'reject'][$data['decision']];
        $this->requests->$method($purchase, $request->user(), $data['step'], (int) $data['round'], (string) ($data['comment'] ?? ''));

        return redirect()->route('requests.show', $purchase)->with('status', __('ui.request.decided.'.$data['decision']));
    }

    public function withdraw(Request $request, PurchaseRequest $purchase)
    {
        $this->requests->withdraw($purchase, $request->user());

        return back()->with('status', __('ui.saved'));
    }

    public function cancel(Request $request, PurchaseRequest $purchase)
    {
        $data = $request->validate(['comment' => 'required|string|max:2000']);
        $this->requests->cancel($purchase, $request->user(), $data['comment']);

        return back()->with('status', __('ui.saved'));
    }

    public function move(Request $request, PurchaseRequest $purchase)
    {
        $data = $request->validate(['to' => 'required|in:ordered,received,closed,paid', 'comment' => 'nullable|string|max:2000']);
        $this->requests->move($purchase, $request->user(), $data['to'], $data['comment'] ?? null);

        return back()->with('status', __('ui.saved'));
    }

    public function attach(Request $request, PurchaseRequest $purchase)
    {
        $this->authorizeView($request, $purchase);
        abort_unless($this->canAttach($purchase, $request->user()), 403);
        $data = $request->validate([
            'file' => 'required|file|max:'.config('portal.attachments.max_kb'),
            'kind' => ['required', Rule::in(Document::KINDS)],
            'doc_number' => 'nullable|string|max:60',
            'doc_date' => 'nullable|date|before_or_equal:today',
            'supplier_vat_number' => 'nullable|string|max:20',
            'net' => 'nullable|string|max:20',
            'vat' => 'nullable|string|max:20',
            'gross' => 'nullable|string|max:20',
        ]);
        $document = $this->documents->store($purchase, $request->user(), $request->file('file'), [
            'kind' => $data['kind'],
            'doc_number' => $data['doc_number'] ?? null,
            'doc_date' => $data['doc_date'] ?? null,
            'supplier_vat_number' => $data['kind'] === 'invoice' ? ($data['supplier_vat_number'] ?? null) : null,
            ...$this->amounts($data),
        ]);

        $back = back()->with('status', __('ui.documents.added'));

        return $this->documents->duplicates($document)->isEmpty() ? $back : $back->withErrors(['file' => __('ui.documents.duplicate')]);
    }

    /** An invoice has net, VAT and total; a retail receipt has only the total. */
    private function amounts(array $data): array
    {
        $read = function (string $key) use ($data): ?int {
            if (blank($data[$key] ?? null)) {
                return null;
            }

            return Money::parse($data[$key]) ?? throw ValidationException::withMessages([$key => __('ui.request.bad_amount')]);
        };
        if (! in_array($data['kind'], ['invoice', 'receipt'], true)) {
            return ['net' => null, 'vat' => null, 'gross' => $read('gross')];
        }
        if ($data['kind'] === 'receipt') {
            return ['net' => null, 'vat' => null, 'gross' => $read('gross') ?? throw ValidationException::withMessages(['gross' => __('ui.documents.total_needed')])];
        }
        [$net, $vat, $gross] = [$read('net'), $read('vat'), $read('gross')];
        if ($net === null || $vat === null) {
            throw ValidationException::withMessages(['net' => __('ui.documents.invoice_needs')]);
        }
        if ($gross !== null && $gross !== $net + $vat) {
            throw ValidationException::withMessages(['gross' => __('ui.documents.does_not_add_up')]);
        }

        return ['net' => $net, 'vat' => $vat, 'gross' => $net + $vat];
    }

    public function document(Request $request, Document $document)
    {
        $this->authorizeView($request, $document->purchaseRequest);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return response()->file(Storage::disk('local')->path($document->path), [
            'Content-Type' => $document->mime,
            'Content-Disposition' => 'inline; filename="document-'.$document->id.'.'.pathinfo($document->path, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function removeDocument(Request $request, Document $document)
    {
        $purchase = $document->purchaseRequest;
        // Once it has been submitted for signature, what was attached stays.
        abort_unless($document->user_id === $request->user()->id && $purchase->isEditable()
            && $purchase->requester_id === $request->user()->id, 403);
        Audit::log('document.removed', $purchase, ['document' => $document->id]);
        $document->delete();

        return back()->with('status', __('ui.saved'));
    }

    private function canAttach(PurchaseRequest $r, $user): bool
    {
        if (in_array($r->status, ['closed', 'paid', 'rejected', 'cancelled'], true)) {
            return false;
        }
        if ($r->requester_id === $user->id) {
            return true;
        }

        $handles = $r->type === 'purchase' ? $this->requests->isBuyer($user) : $this->requests->isPayer($user);

        return ! $r->isEditable() && ($handles || $user->isFinance() || $this->flow->canDecide($r, $user));
    }

    private function authorizeView(Request $request, PurchaseRequest $purchase): void
    {
        abort_unless(PurchaseRequest::query()->visibleTo($request->user())->whereKey($purchase->id)->exists()
            || $this->flow->canDecide($purchase, $request->user()), 403);
    }

    private function form(Request $request, PurchaseRequest $purchase)
    {
        $definition = Forms::get($purchase->type);

        return view('requests.form', [
            'r' => $purchase->loadMissing(['lines', 'documents']),
            'definition' => $definition,
            'departments' => $this->departmentChoices($request, $definition),
            'suppliers' => PurchaseRequest::query()->visibleTo($request->user())->distinct()->orderBy('supplier')->limit(200)->pluck('supplier'),
        ]);
    }

    /** Every department, the person's own preselected; only their own when the form says so. */
    private function departmentChoices(Request $request, array $definition)
    {
        $ownOnly = collect($definition['fields'])->firstWhere('key', 'department')['own_only'] ?? false;

        return $ownOnly ? $request->user()->departments()->get() : Department::orderBy('sort_order')->get();
    }

    private function persist(Request $request, ?PurchaseRequest $purchase)
    {
        // A request keeps the form it was started with.
        $type = $purchase?->type ?? $request->input('type');
        abort_unless(in_array($type, PurchaseRequest::TYPES, true), 422);
        $definition = Forms::get($type);
        $on = array_column(array_filter($definition['fields'], fn ($f) => $f['enabled']), 'key');
        $keys = fn (array $list, ?string $current) => array_column(Catalog::choices($list, $current), 'key');
        $label = fn (string $key) => Forms::label($type, $key);

        $data = $request->validate([
            'department_id' => ['required', Rule::in($this->departmentChoices($request, $definition)->pluck('id')->all())],
            'category' => ['nullable', Rule::in($keys(Catalog::categories(), $purchase?->category))],
            'supplier' => 'required|string|max:160',
            'needed_by' => 'nullable|date',
            'justification' => 'nullable|string|max:3000',
            'payment_method' => ['nullable', Rule::in($keys(Catalog::paymentMethods(), $purchase?->payment_method))],
            'return_method' => ['nullable', Rule::in($keys(Catalog::returnMethods(), $purchase?->return_method))],
            'notes' => 'nullable|string|max:3000',
            'over_limit_reason' => 'nullable|string|max:1000',
            'document_type' => ['required', Rule::in(PurchaseRequest::DOCUMENT_TYPES)],
            'extra' => 'nullable|array',
            'lines' => 'nullable|array|max:100',
            'lines.*.description' => 'nullable|string|max:255',
            'lines.*.product_code' => 'nullable|string|max:80',
            'lines.*.quantity' => 'nullable|string|max:20',
            'lines.*.unit_price' => 'nullable|string|max:20',
            'lines.*.monthly_consumption' => 'nullable|string|max:80',
            'lines.*.vat_rate' => ['nullable', Rule::in(Catalog::vatRates())],
        ], ['department_id.required' => __('ui.request.no_department')], [
            'supplier' => $label('supplier'), 'needed_by' => $label('needed_by'),
        ]);
        $data['type'] = $type;
        // A field that is switched off is not taken from the browser.
        foreach (['category', 'needed_by', 'payment_method', 'return_method', 'notes'] as $key) {
            $data[$key] = in_array($key, $on, true) ? ($data[$key] ?? null) : null;
        }
        $data['justification'] = in_array('justification', $on, true) ? (string) ($data['justification'] ?? '') : '';
        $data['extra'] = $this->extra($request, $type) ?: null;

        $lines = [];
        foreach ((array) ($data['lines'] ?? []) as $i => $line) {
            if (blank($line['description'] ?? null) && blank($line['unit_price'] ?? null)) {
                continue;
            }
            $quantity = Money::parse($line['quantity'] ?? '1', 3);
            $price = Money::parse($line['unit_price'] ?? '');
            if (blank($line['description'] ?? null) || ! $quantity || $quantity > 1_000_000_000 || $price === null || $price > 1_000_000_000) {
                throw ValidationException::withMessages(['lines' => __('ui.request.bad_line', ['n' => count($lines) + 1])]);
            }
            $lines[] = [
                'description' => $line['description'],
                'product_code' => $definition['columns']['product_code'] ? ($line['product_code'] ?? null) : null,
                'quantity' => $quantity, 'unit_price' => $price,
                'monthly_consumption' => $definition['columns']['monthly_consumption'] ? ($line['monthly_consumption'] ?? null) : null,
                'vat_rate' => $line['vat_rate'] ?? null,
            ];
        }
        unset($data['lines']);
        $saved = $this->requests->save($purchase, $request->user(), $data, $lines);

        // Files picked on the form are stored with the draft.
        $request->validate([
            'files' => 'nullable|array|max:10', 'files.*' => 'file|max:'.config('portal.attachments.max_kb'),
            'files_kind' => ['nullable', Rule::in(Document::KINDS)],
        ]);
        foreach ((array) $request->file('files') as $file) {
            // Amounts for invoices and receipts are those of the request until finance attaches otherwise.
            $kind = $request->input('files_kind', 'quote');
            $this->documents->store($saved, $request->user(), $file, ['kind' => $kind]);
        }

        if ($request->input('action') === 'submit') {
            try {
                $this->requests->submit($saved, $request->user());
            } catch (ValidationException $e) {
                // The draft is saved; show what is missing on it.
                return redirect()->route('requests.edit', $saved)->withErrors($e->errors());
            }

            return redirect()->route('requests.show', $saved)->with('status', __('ui.request.sent', ['code' => $saved->code()]));
        }

        return redirect()->route('requests.show', $saved)->with('status', __('ui.request.draft_saved'));
    }

    /** The company's own fields, each stored with its label and readable value. */
    private function extra(Request $request, string $type): array
    {
        $rules = [];
        $names = [];
        $fields = Forms::custom($type);
        foreach ($fields as $f) {
            $name = 'extra.'.$f['key'];
            $names[$name] = loc($f['label']);
            $rules[$name] = match ($f['type']) {
                'textarea' => 'nullable|string|max:3000',
                'date' => 'nullable|date',
                'checkbox' => 'nullable|boolean',
                'number' => ['nullable', 'string', 'max:20', fn ($a, $v, $fail) => Money::parse($v, 3) === null ? $fail(__('ui.request.bad_number', ['field' => loc($f['label'])])) : null],
                'select' => ['nullable', Rule::in(array_keys($this->optionNames($f)))],
                default => 'nullable|string|max:255',
            };
        }
        $request->validate($rules, [], $names);

        $extra = [];
        foreach ($fields as $f) {
            $value = $request->input('extra.'.$f['key']);
            if (blank($value) || ($f['type'] === 'checkbox' && ! filter_var($value, FILTER_VALIDATE_BOOLEAN))) {
                continue;
            }
            $value = (string) $value;
            $text = match ($f['type']) {
                'checkbox' => ['el' => 'Ναι', 'en' => 'Yes'],
                'date' => date('d/m/Y', strtotime($value)),
                'select' => $this->optionNames($f)[$value] ?? $value,
                default => $value,
            };
            $extra[] = ['key' => $f['key'], 'label' => $f['label'], 'type' => $f['type'], 'value' => $value, 'text' => $text];
        }

        return $extra;
    }

    /** @return array<int|string, mixed> value => name, for a drop-down field */
    private function optionNames(array $field): array
    {
        if ($field['source'] === 'departments') {
            return Department::orderBy('sort_order')->get()->mapWithKeys(fn (Department $d) => [$d->id => $d->name])->all();
        }

        return array_column($field['options'], 'name', 'key');
    }
}
