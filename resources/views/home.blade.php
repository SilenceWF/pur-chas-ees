@extends('layouts.app')

@section('content')
<h1 class="text-3xl sm:text-4xl">{{ __('ui.home.hello', ['name' => \Illuminate\Support\Str::before(auth()->user()->name.' ', ' ')]) }}</h1>
<p class="mt-1 text-muted">{{ __('ui.home.lead') }}</p>

@unless ($hasDepartment)
    <p class="mt-4 rounded-2xl bg-warn/10 px-5 py-4 font-semibold text-warn" role="alert">{{ __('ui.request.no_department') }}</p>
@endunless

<div class="mt-6 grid gap-5 md:grid-cols-2">
    @foreach (\App\Models\PurchaseRequest::TYPES as $type)
        @php($definition = \App\Support\Forms::get($type))
        <a href="{{ route('requests.create', $type === 'reimbursement' ? ['type' => $type] : []) }}"
            class="group flex flex-col overflow-hidden rounded-2xl border border-line bg-surface transition hover:-translate-y-0.5 hover:border-brand hover:shadow-lg">
            <span class="block p-3 pb-0">@include('partials.art.'.$type, ['class' => 'h-auto w-full'])</span>
            <span class="flex flex-1 flex-col gap-3 p-5 sm:p-6">
                <span class="text-xl font-extrabold tracking-tight">{{ loc($definition['title']) }}</span>
                <span class="text-muted">{{ loc($definition['summary']) }}</span>
                @include('requests._chain', ['steps' => $chains[$type], 'type' => $type])
                <span class="mt-auto pt-2"><span class="{{ $type === 'purchase' ? 'btn-primary' : 'btn-dark' }} group-hover:brightness-110">{{ __('ui.cards.start.'.$type) }}{!! icon_svg('arrow-right', 'size-4') !!}</span></span>
            </span>
        </a>
    @endforeach
</div>

@if ($confirm->isNotEmpty())
    <section class="card mt-6 !border-brand">
        <h2 class="text-xl">{{ __('ui.home.confirm') }} <span class="tag">{{ $confirm->count() }}</span></h2>
        <p class="mt-1 text-sm text-muted">{{ __('ui.home.confirm_lead') }}</p>
        @include('requests._list', ['items' => $confirm])
    </section>
@endif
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
