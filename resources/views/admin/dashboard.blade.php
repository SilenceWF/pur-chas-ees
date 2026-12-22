@extends('layouts.app', ['title' => __('admin.nav.dashboard')])

@section('content')
@include('admin._nav')
<h1 class="text-3xl sm:text-4xl">{{ __('admin.nav.dashboard') }}</h1>
@if ($gaps)
    <div class="mt-6 rounded-2xl border border-warn/40 bg-warn/10 px-5 py-4 font-semibold text-warn" role="alert">
        <ul>@foreach ($gaps as $gap)<li>{{ $gap }}</li>@endforeach</ul>
    </div>
@endif
<div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
    <div class="kpi"><b>{{ $people }}</b><span>{{ __('admin.dashboard.people') }}</span></div>
    @foreach (['in_approval', 'approved', 'ordered'] as $s)
        <div class="kpi"><b>{{ $byStatus[$s] ?? 0 }}</b><span>{{ __('ui.status.'.$s) }}</span></div>
    @endforeach
</div>
<section class="card mt-6 overflow-x-auto">
    <h2 class="text-xl">{{ __('admin.dashboard.spend') }}</h2>
    <table class="table-clean table-stack mt-3 w-full">
        <thead><tr><th>{{ __('ui.request.fields.department') }}</th><th>{{ __('admin.dashboard.manager') }}</th><th>{{ __('admin.dashboard.count') }}</th><th class="!text-right">{{ __('ui.request.totals.gross') }}</th></tr></thead>
        <tbody>
            @foreach ($departments as $d)
                <tr>
                    <td data-l="{{ __('ui.request.fields.department') }}" class="font-semibold">{{ $d->label() }}</td>
                    <td data-l="{{ __('admin.dashboard.manager') }}">{{ $d->users->where('pivot.is_lead', true)->pluck('name')->implode(', ') ?: '—' }}</td>
                    <td data-l="{{ __('admin.dashboard.count') }}">{{ $spend[$d->id]->n ?? 0 }}</td>
                    <td data-l="{{ __('ui.request.totals.gross') }}" class="tabular-nums sm:text-right">{{ \App\Support\Money::format((int) ($spend[$d->id]->total ?? 0)) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
@endsection
