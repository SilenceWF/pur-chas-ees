@extends('layouts.app', ['title' => __('ui.export.title')])

@section('content')
<h1 class="text-3xl sm:text-4xl">{{ __('ui.export.title') }}</h1>
<p class="mt-1 text-muted">{{ __('ui.export.lead') }}</p>
<section class="card mt-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl">{{ __('ui.export.ready') }} <span class="tag">{{ $ready->count() }}</span></h2>
        @if ($ready->isNotEmpty())
            <form method="POST" action="{{ route('exports.store') }}">@csrf<button class="btn-primary">{{ __('ui.export.create') }}</button></form>
        @endif
    </div>
    @if ($ready->isEmpty())
        <p class="mt-2 text-muted">{{ __('ui.export.nothing') }}</p>
    @else
        @include('requests._list', ['items' => $ready])
    @endif
</section>
<section class="card mt-6">
    <h2 class="text-xl">{{ __('ui.export.batches') }}</h2>
    <ul class="mt-2 divide-y divide-line">
        @foreach ($batches as $b)
            <li class="flex flex-wrap items-center gap-3 py-2">
                <span class="font-bold">#{{ $b->id }}</span>
                <span class="text-sm text-muted">{{ local_dt($b->created_at) }} · {{ $b->user->name }} · {{ trans_choice('ui.export.count', $b->requests_count) }}</span>
                <span class="ms-auto flex gap-2">
                    <a class="btn btn-sm" href="{{ route('exports.excel', $b) }}">Excel</a>
                    <a class="btn btn-sm" href="{{ route('exports.zip', $b) }}">{{ __('ui.export.documents') }}</a>
                </span>
            </li>
        @endforeach
    </ul>
    <div class="mt-3">{{ $batches->links() }}</div>
</section>
@endsection
