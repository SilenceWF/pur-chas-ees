@php
    use App\Support\Catalog;
    use App\Support\Money;
    $invoice = $r->document_type === 'invoice';
    $signed = $r->signatures();
    $reimbursement = $r->type === 'reimbursement';
    $rows = [
        __('ui.pdf.request_date') => $r->submitted_at ? local_dt($r->submitted_at, 'd/m/Y') : '',
        __('ui.request.fields.requester') => $r->requester->name,
        __($reimbursement ? 'ui.request.fields.shop' : 'ui.request.fields.supplier') => $r->supplier,
        __($reimbursement ? 'ui.request.fields.bought_on' : 'ui.request.fields.needed_by') => $r->needed_by?->format('d/m/Y'),
        __('ui.request.fields.justification') => $r->justification,
        __('ui.request.fields.payment_method') => $r->payment_method ? Catalog::paymentName($r->payment_method) : '',
        __('ui.request.fields.notes') => $r->notes,
    ];
    $columns = $invoice ? 6 : 5;
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 36px 40px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .head td { padding-bottom: 10px; }
    .letterhead { text-align: right; font-size: 8.5px; color: #555; white-space: pre-line; }
    .title { border: 1px solid #000; text-align: center; font-size: 14px; font-weight: bold; padding: 5px; margin: 6px 0 12px; }
    .fields td { padding: 4px 6px; }
    .fields td:first-child { width: 30%; text-align: right; font-style: italic; }
    .lines { margin-top: 14px; }
    .lines th { background: #000; color: #fff; padding: 5px; font-style: italic; }
    .lines td { border: 1px solid #000; padding: 4px 6px; }
    .num { text-align: right; white-space: nowrap; }
    .sign { margin-top: 60px; table-layout: fixed; }
    .sign td { text-align: center; padding: 0 4px; font-style: italic; }
    .sign .name { font-style: normal; font-weight: bold; padding-top: 30px; }
    .sign .date { font-style: normal; font-size: 8.5px; color: #555; }
    .state { margin-top: 24px; font-size: 9px; color: #555; }
</style>
</head>
<body>
<table class="head"><tr>
    <td>@if ($logo)<img src="{{ $logo }}" style="max-height:70px; max-width:200px">@else<b>{{ setting('company.legal_name', setting('company.name')) }}</b>@endif</td>
    <td class="letterhead">{{ setting('company.letterhead') }}</td>
</tr></table>
<table><tr><td>{{ __('ui.pdf.expense_no') }}: <b>{{ $r->number ?? '—' }}</b></td><td style="text-align:right">{{ __('ui.request.fields.department') }}: <b>{{ $r->department?->label() }}</b></td></tr></table>
<div class="title">{{ upper(__('ui.pdf.title.'.$r->type)) }}</div>
<table class="fields">
    @foreach ($rows as $label => $value)
        <tr><td>{{ $label }}:</td><td>{!! nl2br(e($value)) !!}</td></tr>
    @endforeach
</table>
<table class="lines">
    <thead><tr><th>{{ __('ui.lines.description') }}</th><th>{{ __('ui.lines.quantity') }}</th><th>{{ __($invoice ? 'ui.lines.unit_price_net' : 'ui.lines.unit_price') }}</th><th>{{ __('ui.lines.monthly') }}</th>@if ($invoice)<th>{{ __('ui.lines.vat_rate') }}</th>@endif<th>{{ __('ui.lines.amount') }}</th></tr></thead>
    <tbody>
        @foreach ($r->lines as $l)
            <tr>
                <td>{{ $l->description }}@if ($l->product_code)<br>{{ __('ui.lines.code') }}: {{ $l->product_code }}@endif</td>
                <td class="num">{{ Money::number($l->quantity, 3) }}</td>
                <td class="num">{{ Money::format($l->unit_price) }}</td>
                <td>{{ $l->monthly_consumption }}</td>
                @if ($invoice)<td class="num">{{ Money::number((int) $l->vat_rate, 2) }}%</td>@endif
                <td class="num">{{ Money::format($l->net) }}</td>
            </tr>
        @endforeach
        @if ($invoice)
            <tr><td colspan="{{ $columns - 1 }}" class="num">{{ __('ui.request.totals.net') }}</td><td class="num">{{ Money::format($r->total_net) }}</td></tr>
            <tr><td colspan="{{ $columns - 1 }}" class="num">{{ __('ui.request.totals.vat') }}</td><td class="num">{{ Money::format($r->total_vat) }}</td></tr>
        @endif
        <tr><td colspan="{{ $columns - 1 }}" class="num"><b>{{ __('ui.pdf.grand_total') }}</b></td><td class="num"><b>{{ Money::format($r->total_gross) }}</b></td></tr>
    </tbody>
</table>
<table class="sign">
    <tr>
        <td>{{ __('ui.request.fields.requester') }}</td>
        @foreach ($r->steps ?? [] as $step)<td>{{ loc($step['name']) }}</td>@endforeach
    </tr>
    <tr>
        <td class="name">{{ $r->requester->name }}</td>
        @foreach ($r->steps ?? [] as $step)<td class="name">{{ ($signed[$step['key']] ?? null)?->user?->name }}</td>@endforeach
    </tr>
    <tr>
        <td class="date">{{ $r->submitted_at ? local_dt($r->submitted_at) : '' }}</td>
        @foreach ($r->steps ?? [] as $step)
            @php($e = $signed[$step['key']] ?? null)
            <td class="date">{{ $e ? ($e->action === 'approved' ? local_dt($e->created_at) : __('ui.request.skipped')) : '' }}</td>
        @endforeach
    </tr>
</table>
<p class="state">{{ __('ui.pdf.state', ['status' => __('ui.status.'.$r->status), 'date' => local_dt(now())]) }}</p>
</body>
</html>
