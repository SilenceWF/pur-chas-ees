@php
    use App\Support\Catalog;
    use App\Support\Money;
    $invoice = $r->document_type === 'invoice';
    $signed = $r->signatures();
    $reimbursement = $r->type === 'reimbursement';
    $columnsOn = \App\Support\Forms::get($r->type)['columns'];
    $code = $columnsOn['product_code'] || $r->lines->contains(fn ($l) => filled($l->product_code));
    $monthly = $columnsOn['monthly_consumption'] || $r->lines->contains(fn ($l) => filled($l->monthly_consumption));
    $rows = [
        ['label' => __('ui.pdf.request_date'), 'value' => $r->submitted_at ? local_dt($r->submitted_at, 'd/m/Y') : ''],
        ['label' => __('ui.request.fields.requester'), 'value' => $r->requester->name],
        ...array_filter(\App\Support\RequestFacts::of($r), fn ($f) => $f['key'] !== 'department'),
    ];
    $paid = $reimbursement ? $r->events->firstWhere('action', 'paid') : null;
    $columns = 4 + ($invoice ? 1 : 0) + ($monthly ? 1 : 0);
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
<div class="title">{{ upper(loc(\App\Support\Forms::get($r->type)['pdf_title'])) }}</div>
<table class="fields">
    @foreach ($rows as $row)
        <tr><td>{{ $row['label'] }}:</td><td>{!! nl2br(e($row['value'])) !!}</td></tr>
    @endforeach
</table>
<table class="lines">
    <thead><tr><th>{{ __('ui.lines.description') }}</th><th>{{ __('ui.lines.quantity') }}</th><th>{{ __($invoice ? 'ui.lines.unit_price_net' : 'ui.lines.unit_price') }}</th>@if ($monthly)<th>{{ __('ui.lines.monthly') }}</th>@endif @if ($invoice)<th>{{ __('ui.lines.vat_rate') }}</th>@endif<th>{{ __('ui.lines.amount') }}</th></tr></thead>
    <tbody>
        @foreach ($r->lines as $l)
            <tr>
                <td>{{ $l->description }}@if ($code && $l->product_code)<br>{{ __('ui.lines.code') }}: {{ $l->product_code }}@endif</td>
                <td class="num">{{ Money::number($l->quantity, 3) }}</td>
                <td class="num">{{ Money::format($l->unit_price) }}</td>
                @if ($monthly)<td>{{ $l->monthly_consumption }}</td>@endif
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
        @if ($reimbursement)<td>{{ __('ui.pdf.money_back') }}</td>@endif
    </tr>
    <tr>
        <td class="name">{{ $r->requester->name }}</td>
        @foreach ($r->steps ?? [] as $step)<td class="name">{{ ($signed[$step['key']] ?? null)?->user?->name }}</td>@endforeach
        @if ($reimbursement)<td class="name">{{ $paid?->user?->name }}</td>@endif
    </tr>
    <tr>
        <td class="date">{{ $r->submitted_at ? local_dt($r->submitted_at) : '' }}</td>
        @foreach ($r->steps ?? [] as $step)
            @php($e = $signed[$step['key']] ?? null)
            <td class="date">{{ $e ? ($e->action === 'approved' ? local_dt($e->created_at) : __('ui.request.skipped')) : '' }}</td>
        @endforeach
        @if ($reimbursement)<td class="date">{{ $paid ? local_dt($paid->created_at) : '' }}</td>@endif
    </tr>
</table>
<p class="state">{{ __('ui.pdf.state', ['status' => __('ui.status.'.$r->status), 'date' => local_dt(now())]) }}</p>
</body>
</html>
