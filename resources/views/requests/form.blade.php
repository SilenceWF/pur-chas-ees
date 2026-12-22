@extends('layouts.app', ['title' => __('ui.request.form_title.'.$r->type)])

@section('content')
@php
    use App\Support\Catalog;
    use App\Support\Money;
    $old = old('lines');
    $lines = $old !== null ? array_values($old) : $r->lines->map(fn ($l) => [
        'description' => $l->description, 'product_code' => $l->product_code,
        'quantity' => Money::number($l->quantity, 3), 'unit_price' => Money::number($l->unit_price, 2),
        'monthly_consumption' => $l->monthly_consumption, 'vat_rate' => $l->vat_rate ?? Catalog::vatRates()[0],
    ])->all();
    $config = [
        'lines' => $lines, 'documentType' => old('document_type', $r->document_type), 'vatRate' => Catalog::vatRates()[0],
        'thousands' => app()->getLocale() === 'el' ? '.' : ',', 'locale' => app()->getLocale() === 'el' ? 'el-GR' : 'en-GB',
        'currency' => setting('currency', 'EUR'),
    ];
    $reimbursement = $r->type === 'reimbursement';
@endphp
<h1 class="text-3xl sm:text-4xl">{{ __('ui.request.form_title.'.$r->type) }}@if ($r->number) <span class="text-muted">{{ $r->number }}</span>@endif</h1>
<p class="mt-1 text-muted">{{ __('ui.request.form_lead.'.$r->type) }}</p>

@if ($departments->isEmpty())
    <p class="card mt-6 font-semibold text-bad">{{ __('ui.request.no_department') }}</p>
@else
<form method="POST" enctype="multipart/form-data" action="{{ $r->exists ? route('requests.update', $r) : route('requests.store') }}" x-data="requestForm(@js($config))" class="mt-6 grid gap-6">
    @csrf
    @if ($r->exists) @method('PUT') @endif
    <input type="hidden" name="type" value="{{ $r->type }}">

    <section class="card grid gap-4 sm:grid-cols-2">
        <label><span class="label">{{ __('ui.request.fields.department') }}</span>
            <select class="field" name="department_id" required>
                @foreach ($departments as $d)<option value="{{ $d->id }}" @selected((int) old('department_id', $r->department_id) === $d->id)>{{ $d->label() }}</option>@endforeach
            </select>
        </label>
        @if (Catalog::categories())
            <label><span class="label">{{ __('ui.request.fields.category') }}</span>
                <select class="field" name="category">
                    <option value="">—</option>
                    @foreach (Catalog::categories() as $c)
                        <option value="{{ $c['key'] }}" @selected(old('category', $r->category) === $c['key'])>{{ loc($c['name']) }}@isset($c['limit']) ({{ __('ui.request.limit', ['limit' => Money::format($c['limit'])]) }})@endisset</option>
                    @endforeach
                </select>
            </label>
        @endif
        <label><span class="label">{{ __($reimbursement ? 'ui.request.fields.shop' : 'ui.request.fields.supplier') }} *</span>
            <input class="field" name="supplier" value="{{ old('supplier', $r->supplier) }}" list="suppliers" required maxlength="160">
            <datalist id="suppliers">@foreach ($suppliers as $s)<option value="{{ $s }}">@endforeach</datalist>
        </label>
        <label><span class="label">{{ __($reimbursement ? 'ui.request.fields.bought_on' : 'ui.request.fields.needed_by') }}</span>
            <input class="field" type="date" name="needed_by" value="{{ old('needed_by', $r->needed_by?->format('Y-m-d')) }}">
        </label>
        <label class="sm:col-span-2"><span class="label">{{ __('ui.request.fields.justification') }} *</span>
            <textarea class="field py-2" name="justification" rows="3" required maxlength="3000">{{ old('justification', $r->justification) }}</textarea>
        </label>
        @if (Catalog::paymentMethods())
            <label><span class="label">{{ __('ui.request.fields.payment_method') }}</span>
                <select class="field" name="payment_method">
                    <option value="">—</option>
                    @foreach (Catalog::paymentMethods() as $p)<option value="{{ $p['key'] }}" @selected(old('payment_method', $r->payment_method) === $p['key'])>{{ loc($p['name']) }}</option>@endforeach
                </select>
            </label>
        @endif
        <fieldset>
            <legend class="label">{{ __('ui.request.fields.document_type') }}</legend>
            <div class="flex flex-wrap gap-4">
                @foreach (\App\Models\PurchaseRequest::DOCUMENT_TYPES as $t)
                    <label class="flex min-h-11 items-center gap-2 font-semibold"><input type="radio" name="document_type" value="{{ $t }}" x-model="documentType">{{ __('ui.document_types.'.$t) }}</label>
                @endforeach
            </div>
            <span class="hint" x-text="documentType === 'invoice' ? @js(__('ui.request.invoice_hint')) : @js(__('ui.request.receipt_hint'))"></span>
        </fieldset>
    </section>

    <section class="card">
        <h2 class="text-xl">{{ __('ui.lines.title') }}</h2>
        <template x-for="(line, i) in lines" :key="i">
            <div class="mt-4 grid grid-cols-2 gap-3 border-b border-line pb-4 sm:grid-cols-12">
                <label class="col-span-2 sm:col-span-5"><span class="label">{{ __('ui.lines.description') }}</span><input class="field" :name="`lines[${i}][description]`" x-model="line.description" maxlength="255"></label>
                <label class="col-span-2 sm:col-span-3"><span class="label">{{ __('ui.lines.code') }}</span><input class="field" :name="`lines[${i}][product_code]`" x-model="line.product_code" maxlength="80"></label>
                <label class="col-span-2 sm:col-span-4"><span class="label">{{ __('ui.lines.monthly') }}</span><input class="field" :name="`lines[${i}][monthly_consumption]`" x-model="line.monthly_consumption" maxlength="80"></label>
                <label class="sm:col-span-2"><span class="label">{{ __('ui.lines.quantity') }}</span><input class="field" inputmode="decimal" :name="`lines[${i}][quantity]`" x-model="line.quantity"></label>
                <label class="sm:col-span-3"><span class="label" x-text="documentType === 'invoice' ? @js(__('ui.lines.unit_price_net')) : @js(__('ui.lines.unit_price'))"></span><input class="field" inputmode="decimal" :name="`lines[${i}][unit_price]`" x-model="line.unit_price"></label>
                <label class="sm:col-span-2" x-show="documentType === 'invoice'"><span class="label">{{ __('ui.lines.vat_rate') }}</span>
                    <select class="field" :name="`lines[${i}][vat_rate]`" x-model="line.vat_rate">
                        @foreach (Catalog::vatRates() as $rate)<option value="{{ $rate }}">{{ Money::number($rate, 2) }}%</option>@endforeach
                    </select>
                </label>
                <div class="col-span-2 flex items-end justify-between gap-3 sm:col-span-5" :class="documentType === 'invoice' || 'sm:!col-span-7'">
                    <div><span class="label">{{ __('ui.lines.amount') }}</span><span class="flex min-h-11 items-center font-bold tabular-nums" x-text="money(amount(line))"></span></div>
                    <button type="button" class="icon-btn mb-1" @click="remove(i)" title="{{ __('ui.remove') }}" aria-label="{{ __('ui.remove') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
                </div>
            </div>
        </template>
        <div class="mt-4 flex flex-wrap items-start justify-between gap-4">
            <button type="button" class="btn btn-sm" @click="add()">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.lines.add') }}</button>
            <dl class="grid grid-cols-[auto_auto] gap-x-6 text-right tabular-nums">
                <template x-if="documentType === 'invoice'"><div class="contents">
                    <dt class="text-muted">{{ __('ui.request.totals.net') }}</dt><dd x-text="money(net)"></dd>
                    <dt class="text-muted">{{ __('ui.request.totals.vat') }}</dt><dd x-text="money(vat)"></dd>
                </div></template>
                <dt class="font-extrabold">{{ __('ui.request.totals.gross') }}</dt><dd class="text-xl font-extrabold" x-text="money(net + vat)"></dd>
            </dl>
        </div>
    </section>

    <section class="card grid gap-4">
        <label><span class="label">{{ __('ui.request.fields.notes') }}</span><textarea class="field py-2" name="notes" rows="2" maxlength="3000">{{ old('notes', $r->notes) }}</textarea></label>
        <label><span class="label">{{ __('ui.request.fields.over_limit_reason') }}</span><input class="field" name="over_limit_reason" value="{{ old('over_limit_reason', $r->over_limit_reason) }}" maxlength="1000"><span class="hint">{{ __('ui.request.over_limit_hint') }}</span></label>
        <div class="grid gap-3 sm:grid-cols-[14rem_1fr]">
            <label><span class="label">{{ __('ui.documents.kind') }}</span>
                <select class="field" name="files_kind">
                    @foreach ($reimbursement ? ['receipt', 'invoice', 'other'] : ['quote', 'other'] as $kind)<option value="{{ $kind }}">{{ __('ui.documents.kinds.'.$kind) }}</option>@endforeach
                </select>
            </label>
            <label><span class="label">{{ __($reimbursement ? 'ui.documents.add_receipts' : 'ui.documents.add_quotes') }}</span>
                <input class="field py-2" type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp">
                <span class="hint">{{ __('ui.documents.limits', ['mb' => round(config('portal.attachments.max_kb') / 1024)]) }}</span>
            </label>
        </div>
        @if ($r->documents->isNotEmpty())
            <ul class="text-sm">
                @foreach ($r->documents as $d)<li><a class="underline" href="{{ route('documents.show', $d) }}" target="_blank" rel="noopener">{{ $d->original_name }}</a> · {{ __('ui.documents.kinds.'.$d->kind) }}</li>@endforeach
            </ul>
        @endif
    </section>

    <div class="flex flex-wrap gap-3">
        <button class="btn-primary" name="action" value="submit">{!! icon_svg('send', 'size-4') !!}{{ __('ui.request.submit') }}</button>
        <button class="btn" name="action" value="save">{{ __('ui.request.save_draft') }}</button>
        <a class="btn-ghost" href="{{ $r->exists ? route('requests.show', $r) : route('home') }}">{{ __('ui.cancel') }}</a>
    </div>
</form>
@endif
@endsection
