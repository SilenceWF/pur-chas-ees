@extends('layouts.app', ['title' => loc($definition['title'])])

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
    $enabled = collect($definition['fields'])->where('enabled', true);
    $details = $enabled->whereNotIn('key', \App\Support\Forms::OWN_SECTION);
    $payment = $enabled->firstWhere('key', 'payment_method');
    $return = $enabled->firstWhere('key', 'return_method');
@endphp
<header class="flex flex-wrap items-center gap-5">
    <span class="hidden w-44 flex-none sm:block">@include('partials.art.'.$r->type, ['class' => 'h-auto w-full'])</span>
    <div class="min-w-60 flex-1">
        <h1 class="text-3xl sm:text-4xl">{{ loc($definition['title']) }}@if ($r->number) <span class="text-muted">{{ $r->number }}</span>@endif</h1>
        <p class="mt-1 text-muted">{{ loc($definition['summary']) }}</p>
        <div class="mt-3">@include('requests._chain', ['steps' => app(\App\Services\Flow::class)->steps($r->type), 'type' => $r->type])</div>
    </div>
</header>

@if (auth()->user()->departments()->doesntExist())
    <p class="card mt-6 font-semibold text-bad">{{ __('ui.request.no_department') }}</p>
@else
<form method="POST" enctype="multipart/form-data" action="{{ $r->exists ? route('requests.update', $r) : route('requests.store') }}" x-data="requestForm(@js($config))" class="mt-6 grid gap-6">
    @csrf
    @if ($r->exists) @method('PUT') @endif
    <input type="hidden" name="type" value="{{ $r->type }}">

    @if ($reimbursement)
        {{-- A reimbursement starts from the paper in the person's hand. --}}
        <section class="card">
            @include('requests._heading', ['n' => 1, 'title' => __('ui.sections.receipt')])
            @include('requests._paper')
            <input type="hidden" name="files_kind" :value="documentType">
            <label class="mt-4 block"><span class="label">{{ __('ui.documents.add_receipts') }} *</span>
                <input class="field py-2" type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp">
                <span class="hint">{{ __('ui.documents.limits', ['mb' => round(config('portal.attachments.max_kb') / 1024)]) }}</span>
            </label>
            @include('requests._files')
        </section>
    @endif

    <section class="card">
        @include('requests._heading', ['n' => $reimbursement ? 2 : 1, 'title' => __('ui.sections.details.'.$r->type)])
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            @foreach ($details as $field)
                @include('requests._field')
            @endforeach
        </div>
    </section>

    <section class="card">
        @include('requests._heading', ['n' => $reimbursement ? 3 : 2, 'title' => __('ui.sections.items.'.$r->type)])
        @include('requests._items')
        <label class="mt-4 block"><span class="label">{{ __('ui.request.fields.over_limit_reason') }}</span><input class="field" name="over_limit_reason" value="{{ old('over_limit_reason', $r->over_limit_reason) }}" maxlength="1000"><span class="hint">{{ __('ui.request.over_limit_hint') }}</span></label>
    </section>

    @if (! $reimbursement)
        <section class="card">
            @include('requests._heading', ['n' => 3, 'title' => __('ui.sections.payment')])
            @include('requests._paper')
            @if ($payment)
                <div class="mt-4 grid gap-4 sm:grid-cols-2">@include('requests._field', ['field' => $payment])</div>
            @endif
            <div class="mt-4 grid gap-3 sm:grid-cols-[14rem_1fr]">
                <label><span class="label">{{ __('ui.documents.kind') }}</span>
                    <select class="field" name="files_kind">
                        @foreach (['quote', 'other'] as $kind)<option value="{{ $kind }}">{{ __('ui.documents.kinds.'.$kind) }}</option>@endforeach
                    </select>
                </label>
                <label><span class="label">{{ __('ui.documents.add_quotes') }}</span>
                    <input class="field py-2" type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp">
                    <span class="hint">{{ __('ui.documents.limits', ['mb' => round(config('portal.attachments.max_kb') / 1024)]) }}</span>
                </label>
            </div>
            @include('requests._files')
        </section>
    @elseif ($return)
        <section class="card">
            @include('requests._heading', ['n' => 4, 'title' => __('ui.sections.return')])
            <fieldset class="mt-4">
                <legend class="label">{{ loc($return['label']) }}{{ $return['required'] ? ' *' : '' }}</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (Catalog::choices(Catalog::returnMethods(), $r->return_method) as $m)
                        <label class="flex cursor-pointer items-center gap-4 rounded-2xl border-2 border-line p-4 font-bold transition hover:border-brand has-checked:border-brand has-checked:bg-brand-soft">
                            <input type="radio" name="return_method" value="{{ $m['key'] }}" class="size-5 accent-[var(--brand)]" @checked(old('return_method', $r->return_method) === $m['key']) @required($return['required'])>
                            <span class="flex size-11 items-center justify-center rounded-xl bg-soft">{!! icon_svg(match ($m['key']) { 'cash' => 'banknote', 'salary' => 'calendar-check', default => 'wallet' }, 'size-6') !!}</span>
                            {{ loc($m['name']) }}
                        </label>
                    @endforeach
                </div>
                @if (loc($return['hint']))<span class="hint">{{ loc($return['hint']) }}</span>@endif
            </fieldset>
        </section>
    @endif

    <div class="flex flex-wrap gap-3">
        <button class="btn-primary" name="action" value="submit">{!! icon_svg('send', 'size-4') !!}{{ __('ui.request.submit') }}</button>
        <button class="btn" name="action" value="save" formnovalidate>{{ __('ui.request.save_draft') }}</button>
        <a class="btn-ghost" href="{{ $r->exists ? route('requests.show', $r) : route('home') }}">{{ __('ui.cancel') }}</a>
    </div>
</form>
@endif
@endsection
