@extends('layouts.app', ['title' => __('ui.nav.requests')])

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <h1 class="text-3xl sm:text-4xl">{{ __('ui.nav.requests') }}</h1>
    @include('requests._new')
</div>
<form method="GET" class="mt-6 flex flex-wrap gap-2">
    <input class="field !w-64" type="search" name="q" value="{{ $q }}" placeholder="{{ __('ui.request.search') }}" aria-label="{{ __('ui.request.search') }}">
    <select class="field !w-auto" name="type" aria-label="{{ __('ui.request.fields.type') }}">
        <option value="">{{ __('ui.request.all_types') }}</option>
        @foreach (\App\Models\PurchaseRequest::TYPES as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ __('ui.types.'.$t) }}</option>@endforeach
    </select>
    <select class="field !w-auto" name="status" aria-label="{{ __('ui.request.fields.status') }}">
        <option value="">{{ __('ui.request.all_statuses') }}</option>
        @foreach (\App\Models\PurchaseRequest::STATUSES as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ __('ui.status.'.$s) }}</option>@endforeach
    </select>
    <button class="btn">{{ __('ui.request.filter') }}</button>
</form>
<section class="card mt-4">
    @if ($requests->isEmpty())
        <p class="text-muted">{{ __('ui.request.none_found') }}</p>
    @else
        @include('requests._list', ['items' => $requests])
    @endif
</section>
<div class="mt-4">{{ $requests->links() }}</div>
@endsection
