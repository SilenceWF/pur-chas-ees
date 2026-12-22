@extends('layouts.app')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-3xl sm:text-4xl">{{ __('ui.home.hello', ['name' => \Illuminate\Support\Str::before(auth()->user()->name.' ', ' ')]) }}</h1>
        <p class="mt-1 text-muted">{{ __('ui.home.lead') }}</p>
    </div>
    @include('requests._new')
</div>

@if ($waiting->isNotEmpty())
    <section class="card mt-6 !border-brand">
        <h2 class="text-xl">{{ __('ui.home.waiting') }} <span class="tag">{{ $waiting->count() }}</span></h2>
        @include('requests._list', ['items' => $waiting])
    </section>
@endif
@if ($todo->isNotEmpty())
    <section class="card mt-6">
        <h2 class="text-xl">{{ __('ui.home.todo') }} <span class="tag">{{ $todo->count() }}</span></h2>
        @include('requests._list', ['items' => $todo])
    </section>
@endif
<section class="card mt-6">
    <h2 class="text-xl">{{ __('ui.home.mine') }}</h2>
    @if ($mine->isEmpty())
        <p class="mt-2 text-muted">{{ __('ui.home.none') }}</p>
    @else
        @include('requests._list', ['items' => $mine])
    @endif
</section>
@endsection
