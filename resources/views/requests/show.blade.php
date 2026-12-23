@extends('layouts.app', ['title' => $r->code()])

@section('content')
@php
    use App\Support\Catalog;
    use App\Support\Money;
    $invoice = $r->document_type === 'invoice';
    $signed = $r->signatures();
    $facts = \App\Support\RequestFacts::of($r);
    $columns = \App\Support\Forms::get($r->type)['columns'];
    $code = $columns['product_code'] || $r->lines->contains(fn ($l) => filled($l->product_code));
    $monthly = $columns['monthly_consumption'] || $r->lines->contains(fn ($l) => filled($l->monthly_consumption));
@endphp
<div class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <p class="eyebrow">{{ __('ui.types.'.$r->type) }}</p>
        <h1 class="mt-1 text-3xl sm:text-4xl">{{ $r->code() }} · {{ $r->supplier }}</h1>
        <p class="mt-2">@include('partials.status')</p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if ($mine && $r->isEditable())
            <a class="btn" href="{{ route('requests.edit', $r) }}">{!! icon_svg('pencil', 'size-4') !!}{{ __('ui.edit') }}</a>
            <form method="POST" action="{{ route('requests.submit', $r) }}">@csrf<button class="btn-primary">{!! icon_svg('send', 'size-4') !!}{{ __($r->round ? 'ui.request.resubmit' : 'ui.request.submit') }}</button></form>
        @endif
        @if ($mine && $r->status === 'in_approval')
            <form method="POST" action="{{ route('requests.withdraw', $r) }}">@csrf<button class="btn">{{ __('ui.request.withdraw') }}</button></form>
        @endif
        @if ($mine && $r->status === 'draft' && ! $r->number)
            <form method="POST" action="{{ route('requests.destroy', $r) }}" onsubmit="return confirm(@js(__('ui.request.confirm_delete')))">@csrf @method('DELETE')<button class="btn-danger">{{ __('ui.delete') }}</button></form>
        @endif
        @if ($r->number)
            <a class="btn" href="{{ route('requests.pdf', $r) }}">{!! icon_svg('file-down', 'size-4') !!}PDF</a>
        @endif
    </div>
</div>

@if ($canDecide)
    <form method="POST" action="{{ route('requests.decide', $r) }}" class="card mt-6 !border-brand">
        @csrf
        <input type="hidden" name="step" value="{{ $r->current_step }}">
        <input type="hidden" name="round" value="{{ $r->round }}">
        <h2 class="text-xl">{{ __('ui.request.your_decision', ['step' => loc($r->step()['name'])]) }}</h2>
        <label class="mt-3 block"><span class="label">{{ __('ui.request.comment') }}</span><textarea class="field py-2" name="comment" rows="2" maxlength="2000">{{ old('comment') }}</textarea><span class="hint">{{ __('ui.request.comment_hint') }}</span></label>
        <div class="mt-3 flex flex-wrap gap-2">
            <button class="btn-primary" name="decision" value="approve">{!! icon_svg('check', 'size-4') !!}{{ __('ui.request.approve') }}</button>
            <button class="btn" name="decision" value="return">{!! icon_svg('undo-2', 'size-4') !!}{{ __('ui.request.return') }}</button>
            <button class="btn-danger" name="decision" value="reject">{!! icon_svg('x', 'size-4') !!}{{ __('ui.request.reject') }}</button>
        </div>
    </form>
@endif

@if ($moves || $canCancel)
    <section class="card mt-6 flex flex-wrap items-end gap-3">
        @foreach ($moves as $to)
            <form method="POST" action="{{ route('requests.move', $r) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <input type="hidden" name="to" value="{{ $to }}">
                @if ($to === 'paid' && $mine)<p class="w-full font-semibold">{{ __('ui.request.back_to_you') }}</p>@endif
                <label><span class="label">{{ __('ui.request.note') }}</span><input class="field" name="comment" maxlength="2000"></label>
                <button class="btn-primary">{{ __('ui.request.mark.'.($to === 'paid' && $mine ? 'confirmed' : $to)) }}</button>
            </form>
        @endforeach
        @if ($canCancel)
            <form method="POST" action="{{ route('requests.cancel', $r) }}" class="ms-auto flex flex-wrap items-end gap-2">
                @csrf
                <label><span class="label">{{ __('ui.request.cancel_reason') }}</span><input class="field" name="comment" required maxlength="2000"></label>
                <button class="btn-danger">{{ __('ui.request.cancel_request') }}</button>
            </form>
        @endif
    </section>
@endif

<div class="mt-6 grid gap-6 lg:grid-cols-[1fr_20rem]">
    <div class="grid content-start gap-6">
        <section class="card">
            <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                <div><dt class="text-sm text-muted">{{ __('ui.request.fields.requester') }}</dt><dd class="font-semibold">{{ $r->requester->name }}</dd></div>
                @foreach ($facts as $fact)
                    <div @class(['sm:col-span-2' => $fact['wide']])><dt class="text-sm text-muted">{{ $fact['label'] }}</dt><dd class="prose-app font-semibold">{{ $fact['value'] }}</dd></div>
                @endforeach
                <div><dt class="text-sm text-muted">{{ __('ui.request.fields.document_type') }}</dt><dd class="font-semibold">{{ __('ui.document_types.'.$r->document_type) }}</dd></div>
                @if ($r->submitted_at)<div><dt class="text-sm text-muted">{{ __('ui.request.fields.submitted') }}</dt><dd class="font-semibold">{{ local_dt($r->submitted_at) }}</dd></div>@endif
                @if ($r->over_limit_reason)<div class="sm:col-span-2"><dt class="text-sm text-warn">{{ __('ui.request.fields.over_limit_reason') }}</dt><dd class="prose-app">{{ $r->over_limit_reason }}</dd></div>@endif
            </dl>
        </section>

        <section class="card overflow-x-auto">
            <table class="table-clean table-stack w-full">
                <thead><tr><th>{{ __('ui.lines.description') }}</th><th>{{ __('ui.lines.quantity') }}</th><th>{{ __($invoice ? 'ui.lines.unit_price_net' : 'ui.lines.unit_price') }}</th>@if ($monthly)<th>{{ __('ui.lines.monthly') }}</th>@endif @if ($invoice)<th>{{ __('ui.lines.vat_rate') }}</th>@endif<th class="!text-right">{{ __('ui.lines.amount') }}</th></tr></thead>
                <tbody>
                    @foreach ($r->lines as $l)
                        <tr>
                            <td data-l="{{ __('ui.lines.description') }}"><span class="font-semibold">{{ $l->description }}</span>@if ($code && $l->product_code)<span class="block text-sm text-muted">{{ __('ui.lines.code') }}: {{ $l->product_code }}</span>@endif</td>
                            <td data-l="{{ __('ui.lines.quantity') }}">{{ Money::number($l->quantity, 3) }}</td>
                            <td data-l="{{ __('ui.lines.unit_price') }}">{{ Money::format($l->unit_price) }}</td>
                            @if ($monthly)<td data-l="{{ __('ui.lines.monthly') }}">{{ $l->monthly_consumption }}</td>@endif
                            @if ($invoice)<td data-l="{{ __('ui.lines.vat_rate') }}">{{ Money::number((int) $l->vat_rate, 2) }}%</td>@endif
                            <td data-l="{{ __('ui.lines.amount') }}" class="whitespace-nowrap tabular-nums sm:text-right">{{ Money::format($l->net) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <dl class="mt-4 ms-auto grid w-fit grid-cols-[auto_auto] gap-x-6 text-right tabular-nums">
                @if ($invoice)
                    <dt class="text-muted">{{ __('ui.request.totals.net') }}</dt><dd>{{ Money::format($r->total_net) }}</dd>
                    <dt class="text-muted">{{ __('ui.request.totals.vat') }}</dt><dd>{{ Money::format($r->total_vat) }}</dd>
                @endif
                <dt class="font-extrabold">{{ __('ui.request.totals.gross') }}</dt><dd class="text-xl font-extrabold">{{ Money::format($r->total_gross) }}</dd>
            </dl>
        </section>

        <section class="card">
            <h2 class="text-xl">{{ __('ui.documents.title') }}</h2>
            <ul class="mt-2 divide-y divide-line">
                @forelse ($r->documents as $d)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
                        <a class="font-semibold underline" href="{{ route('documents.show', $d) }}" target="_blank" rel="noopener">{{ $d->original_name }}</a>
                        <span class="tag">{{ __('ui.documents.kinds.'.$d->kind) }}</span>
                        <span class="text-sm text-muted">{{ collect([$d->doc_number, $d->doc_date?->format('d/m/Y'), $d->user->name])->filter()->implode(' · ') }}</span>
                        @if ($d->gross !== null)
                            <span class="ms-auto text-sm tabular-nums">@if ($d->vat !== null){{ __('ui.request.totals.net') }} {{ Money::format($d->net) }} · {{ __('ui.request.totals.vat') }} {{ Money::format($d->vat) }} · @endif<b>{{ Money::format($d->gross) }}</b></span>
                            @if (in_array($d->kind, ['invoice', 'receipt']) && $d->gross !== $r->total_gross)<span class="tag !bg-warn/15 !text-warn">{{ __('ui.documents.differs') }}</span>@endif
                        @endif
                        @if ($duplicates[$d->id]->isNotEmpty())
                            <span class="tag !bg-bad/15 !text-bad">{{ __('ui.documents.duplicate_of', ['codes' => $duplicates[$d->id]->map(fn ($x) => $x->purchaseRequest->code())->implode(', ')]) }}</span>
                        @endif
                        @if ($mine && $r->isEditable() && $d->user_id === auth()->id())
                            <form method="POST" action="{{ route('documents.destroy', $d) }}">@csrf @method('DELETE')<button class="icon-btn" title="{{ __('ui.remove') }}" aria-label="{{ __('ui.remove') }}">{!! icon_svg('trash-2', 'size-4') !!}</button></form>
                        @endif
                    </li>
                @empty
                    <li class="py-2 text-muted">{{ __('ui.documents.none') }}</li>
                @endforelse
            </ul>
            @if ($canAttach)
                <form method="POST" action="{{ route('documents.store', $r) }}" enctype="multipart/form-data" class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-3" x-data="{ kind: @js(old('kind', $r->isEditable() && $r->type === 'purchase' ? 'quote' : ($invoice ? 'invoice' : 'receipt'))) }">
                    @csrf
                    <label><span class="label">{{ __('ui.documents.kind') }}</span><select class="field" name="kind" x-model="kind">@foreach (\App\Models\Document::KINDS as $kind)<option value="{{ $kind }}">{{ __('ui.documents.kinds.'.$kind) }}</option>@endforeach</select></label>
                    <label class="sm:col-span-2"><span class="label">{{ __('ui.documents.file') }}</span><input class="field py-2" type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.webp"></label>
                    <label x-show="kind !== 'other'"><span class="label">{{ __('ui.documents.number') }}</span><input class="field" name="doc_number" value="{{ old('doc_number') }}" maxlength="60"></label>
                    <label x-show="kind !== 'other'"><span class="label">{{ __('ui.documents.date') }}</span><input class="field" type="date" name="doc_date" value="{{ old('doc_date') }}"></label>
                    <label x-show="kind === 'invoice'"><span class="label">{{ __('ui.documents.vat_number') }}</span><input class="field" name="supplier_vat_number" value="{{ old('supplier_vat_number') }}" maxlength="20"></label>
                    <label x-show="kind === 'invoice'"><span class="label">{{ __('ui.request.totals.net') }}</span><input class="field" inputmode="decimal" name="net" value="{{ old('net') }}" :disabled="kind !== 'invoice'"></label>
                    <label x-show="kind === 'invoice'"><span class="label">{{ __('ui.request.totals.vat') }}</span><input class="field" inputmode="decimal" name="vat" value="{{ old('vat') }}" :disabled="kind !== 'invoice'"></label>
                    <label x-show="kind !== 'other'"><span class="label">{{ __('ui.request.totals.gross') }}</span><input class="field" inputmode="decimal" name="gross" value="{{ old('gross') }}"></label>
                    <div class="sm:col-span-3"><button class="btn">{!! icon_svg('paperclip', 'size-4') !!}{{ __('ui.documents.upload') }}</button></div>
                </form>
            @endif
        </section>
    </div>

    <aside class="grid content-start gap-6">
        @if ($r->steps)
            <section class="card">
                <h2 class="text-xl">{{ __('ui.request.signatures') }}</h2>
                <ol class="mt-3 grid gap-3">
                    @foreach ($r->steps as $step)
                        @php($event = $signed[$step['key']] ?? null)
                        <li class="flex gap-3">
                            <span @class(['mt-0.5', 'text-ok' => $event?->action === 'approved', 'text-muted' => $event?->action !== 'approved'])>{!! icon_svg($event ? ($event->action === 'approved' ? 'circle-check' : 'circle-minus') : ($r->current_step === $step['key'] ? 'clock' : 'circle'), 'size-5') !!}</span>
                            <span>
                                <span class="block font-bold">{{ loc($step['name']) }}</span>
                                <span class="block text-sm text-muted">
                                    @if ($event?->action === 'approved') {{ $event->user->name }} · {{ local_dt($event->created_at) }}
                                    @elseif ($event) {{ __('ui.request.skipped') }}
                                    @elseif ($r->current_step === $step['key']) {{ __('ui.request.waiting_for', ['names' => $approvers->pluck('name')->implode(', ') ?: '—']) }}
                                    @else —
                                    @endif
                                </span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
        @if ($r->events->isNotEmpty())
            <section class="card">
                <h2 class="text-xl">{{ __('ui.request.history') }}</h2>
                <ol class="mt-3 grid gap-3 text-sm">
                    @foreach ($r->events->sortByDesc('id') as $e)
                        <li>
                            <span class="font-semibold">{{ __('ui.events.'.($e->action === 'paid' && $e->user_id === $r->requester_id ? 'confirmed' : $e->action)) }}</span>
                            <span class="text-muted">· {{ $e->user?->name ?? __('ui.request.system') }} · {{ local_dt($e->created_at) }}</span>
                            @if ($e->comment)<span class="mt-1 block rounded-lg bg-soft px-3 py-2 [overflow-wrap:anywhere]">{{ $e->comment }}</span>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </aside>
</div>
@endsection
