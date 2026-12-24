{{-- The items and their totals. Runs inside the requestForm Alpine component. --}}
@php
    use App\Support\Catalog;
    use App\Support\Money;
    $code = $definition['columns']['product_code'];
    $monthly = $definition['columns']['monthly_consumption'];
@endphp
<template x-for="(line, i) in lines" :key="i">
    <div class="mt-4 grid grid-cols-2 gap-3 border-b border-line pb-4 sm:grid-cols-12">
        <label class="col-span-2 {{ $code && $monthly ? 'sm:col-span-5' : ($code || $monthly ? 'sm:col-span-8' : 'sm:col-span-12') }}"><span class="label">{{ __('ui.lines.description') }}</span><input class="field" :name="`lines[${i}][description]`" x-model="line.description" maxlength="255"></label>
        @if ($code)<label class="col-span-2 {{ $monthly ? 'sm:col-span-3' : 'sm:col-span-4' }}"><span class="label">{{ __('ui.lines.code') }}</span><input class="field" :name="`lines[${i}][product_code]`" x-model="line.product_code" maxlength="80"></label>@endif
        @if ($monthly)<label class="col-span-2 sm:col-span-4"><span class="label">{{ __('ui.lines.monthly') }}</span><input class="field" :name="`lines[${i}][monthly_consumption]`" x-model="line.monthly_consumption" maxlength="80"></label>@endif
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
