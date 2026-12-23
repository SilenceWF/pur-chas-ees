@extends('layouts.app', ['title' => __('admin.nav.forms')])

@section('content')
@include('admin._nav')
<h1 class="text-3xl sm:text-4xl">{{ __('admin.forms.title') }}</h1>
<p class="mt-1 text-muted">{{ __('admin.forms.lead') }}</p>
<div class="mt-6 grid gap-5 md:grid-cols-2">
    @foreach (\App\Models\PurchaseRequest::TYPES as $type)
        @php($definition = \App\Support\Forms::get($type))
        <section class="card flex flex-col gap-3">
            @include('partials.art.'.$type, ['class' => 'h-auto w-full max-w-sm'])
            <h2 class="text-xl">{{ loc($definition['title']) }}</h2>
            @include('requests._chain', ['steps' => $chains[$type], 'type' => $type])
            <div class="mt-auto pt-2"><a class="btn-primary" href="{{ route('admin.forms.edit', $type) }}">{!! icon_svg('pencil', 'size-4') !!}{{ __('admin.forms.edit') }}</a></div>
        </section>
    @endforeach
</div>
<p class="mt-5"><a class="btn" href="{{ route('admin.lists.edit') }}">{!! icon_svg('list', 'size-4') !!}{{ __('admin.lists.title') }}</a></p>
@endsection
