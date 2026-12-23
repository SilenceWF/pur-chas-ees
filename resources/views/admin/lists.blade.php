@extends('layouts.app', ['title' => __('admin.nav.lists')])

@section('content')
@include('admin._nav')
<h1 class="text-3xl sm:text-4xl">{{ __('admin.lists.title') }}</h1>
<p class="mt-1 text-muted">{!! __('admin.lists.lead', ['departments' => '<a class="underline" href="'.e(route('admin.departments.index')).'">'.e(__('admin.nav.departments')).'</a>']) !!}</p>

<form method="POST" action="{{ route('admin.lists.update') }}" x-data="listEditor(@js($state))" class="mt-6 grid gap-6">
    @csrf @method('PUT')
    @foreach (['categories', 'payment_methods', 'return_methods'] as $list)
        <section class="card">
            <h2 class="text-xl">{{ __('admin.lists.'.$list) }}</h2>
            <ul class="mt-3 grid gap-3">
                <template x-for="(item, i) in {{ $list }}" :key="item._id">
                    <li class="grid gap-2 rounded-xl border border-line p-3 sm:grid-cols-12" :class="item.active || 'opacity-60'">
                        <input type="hidden" :name="`{{ $list }}[${i}][key]`" :value="item.key">
                        <input type="hidden" :name="`{{ $list }}[${i}][active]`" :value="item.active ? 1 : 0">
                        <label class="{{ $list === 'categories' ? 'sm:col-span-3' : 'sm:col-span-4' }}"><span class="label">{{ __('admin.lists.name') }} (EL)</span><input class="field" :name="`{{ $list }}[${i}][name][el]`" x-model="item.name.el" maxlength="80"></label>
                        <label class="{{ $list === 'categories' ? 'sm:col-span-3' : 'sm:col-span-4' }}"><span class="label">{{ __('admin.lists.name') }} (EN)</span><input class="field" :name="`{{ $list }}[${i}][name][en]`" x-model="item.name.en" maxlength="80"></label>
                        @if ($list === 'categories')
                            <label class="sm:col-span-3"><span class="label">{{ __('ui.export.account_code') }}</span><input class="field" :name="`categories[${i}][code]`" x-model="item.code" maxlength="40"></label>
                            <label class="sm:col-span-3"><span class="label">{{ __('admin.lists.limit') }}</span><input class="field" inputmode="decimal" :name="`categories[${i}][limit]`" x-model="item.limit" placeholder="—"></label>
                        @endif
                        <div class="flex flex-wrap items-center gap-3 sm:col-span-full">
                            @if ($list === 'categories')
                                <input type="hidden" :name="`categories[${i}][quote_required]`" :value="item.quote_required ? 1 : 0">
                                <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" class="size-4 accent-[var(--brand)]" x-model="item.quote_required">{{ __('admin.lists.quote_required') }}</label>
                            @endif
                            <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" class="size-4 accent-[var(--brand)]" x-model="item.active">{{ __('admin.lists.active') }}</label>
                            <span class="ms-auto"></span>
                            @include('admin.forms._move', ['list' => $list])
                            <button type="button" class="icon-btn" @click="{{ $list }}.splice(i, 1)" title="{{ __('ui.remove') }}" aria-label="{{ __('ui.remove') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
                        </div>
                    </li>
                </template>
            </ul>
            <button type="button" class="btn btn-sm mt-3" @click="add('{{ $list }}')">{!! icon_svg('plus', 'size-4') !!}{{ __('ui.add') }}</button>
        </section>
    @endforeach
    <section class="card">
        <label><span class="label">{{ __('admin.lists.vat_rates') }}</span><input class="field max-w-sm" name="vat_rates" value="{{ $vat }}" required><span class="hint">{{ __('admin.lists.vat_hint') }}</span></label>
    </section>
    <div><button class="btn-primary">{!! icon_svg('check', 'size-4') !!}{{ __('ui.save') }}</button></div>
</form>
@endsection
