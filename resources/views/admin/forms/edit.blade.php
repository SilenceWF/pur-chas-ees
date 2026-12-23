@extends('layouts.app', ['title' => loc($state['title'])])

@section('content')
@include('admin._nav')
@php($current = \App\Support\Forms::get($type))
<p class="eyebrow"><a href="{{ route('admin.forms.index') }}">{{ __('admin.nav.forms') }}</a></p>
<h1 class="mt-1 text-3xl sm:text-4xl">{{ loc($current['title']) }}</h1>
<p class="mt-1 text-muted">{{ __('admin.forms.edit_lead') }}</p>

<form method="POST" action="{{ route('admin.forms.update', $type) }}" x-data="formEditor(@js($state))" class="mt-6 grid gap-6">
    @csrf @method('PUT')

    <section class="card grid gap-3">
        <h2 class="text-xl">{{ __('admin.forms.texts') }}</h2>
        @include('admin.forms._texts', ['label' => __('admin.forms.form_title'), 'name' => 'title', 'model' => 'title'])
        @include('admin.forms._texts', ['label' => __('admin.forms.summary'), 'name' => 'summary', 'model' => 'summary', 'max' => 300])
        @include('admin.forms._texts', ['label' => __('admin.forms.pdf_title'), 'name' => 'pdf_title', 'model' => 'pdf_title'])
    </section>

    <section class="card">
        <h2 class="text-xl">{{ __('admin.forms.fields') }}</h2>
        <p class="mt-1 text-sm text-muted">{!! __('admin.forms.fields_lead', [
            'lists' => '<a class="underline" href="'.e(route('admin.lists.edit')).'">'.e(__('admin.nav.lists')).'</a>',
            'departments' => '<a class="underline" href="'.e(route('admin.departments.index')).'">'.e(__('admin.nav.departments')).'</a>',
        ]) !!}</p>
        <ul class="mt-4 grid gap-2">
            <template x-for="(f, i) in fields" :key="f._id">
                <li class="rounded-xl border border-line" :class="f.enabled || 'opacity-60'">
                    <div class="flex flex-wrap items-center gap-2 px-3 py-2">
                        <button type="button" class="flex min-w-40 flex-1 cursor-pointer items-center gap-2 text-left font-bold" @click="f.open = !f.open" :aria-expanded="f.open">
                            {!! icon_svg('pencil', 'size-4 text-muted') !!}
                            <span x-text="f.label.{{ app()->getLocale() === 'en' ? 'en' : 'el' }} || f.label.el || f.label.en || @js(__('admin.forms.new_field'))"></span>
                        </button>
                        <span class="tag" x-show="!f.builtin">{{ __('admin.forms.own_field') }}</span>
                        <span class="tag !bg-brand-soft" x-show="f.required && f.enabled">{{ __('admin.forms.required') }}</span>
                        <label class="flex items-center gap-1.5 text-sm font-semibold"><input type="checkbox" class="size-4 accent-[var(--brand)]" x-model="f.enabled" :disabled="@js(\App\Support\Forms::LOCKED).includes(f.key)">{{ __('admin.forms.shown') }}</label>
                        @include('admin.forms._move', ['list' => 'fields'])
                        <button type="button" class="icon-btn" x-show="!f.builtin" @click="fields.splice(i, 1)" title="{{ __('ui.remove') }}" aria-label="{{ __('ui.remove') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
                    </div>

                    <div class="grid gap-3 border-t border-line p-3" x-show="f.open" x-cloak>
                        <input type="hidden" :name="`fields[${i}][key]`" :value="f.key">
                        <input type="hidden" :name="`fields[${i}][enabled]`" :value="f.enabled ? 1 : 0">
                        <input type="hidden" :name="`fields[${i}][required]`" :value="f.required ? 1 : 0">
                        <input type="hidden" :name="`fields[${i}][wide]`" :value="f.wide ? 1 : 0">
                        @include('admin.forms._texts', ['label' => __('admin.forms.label'), 'name' => 'fields[${i}][label]', 'model' => 'f.label'])
                        @include('admin.forms._texts', ['label' => __('admin.forms.hint'), 'name' => 'fields[${i}][hint]', 'model' => 'f.hint', 'max' => 200])
                        <div class="flex flex-wrap items-end gap-4">
                            <label x-show="!f.builtin"><span class="label">{{ __('admin.forms.type') }}</span>
                                <select class="field" :name="`fields[${i}][type]`" x-model="f.type">
                                    @foreach (\App\Support\Forms::FIELD_TYPES as $kind)<option value="{{ $kind }}">{{ __('admin.forms.types.'.$kind) }}</option>@endforeach
                                </select>
                            </label>
                            <label class="flex min-h-11 items-center gap-2 font-semibold"><input type="checkbox" class="size-4 accent-[var(--brand)]" x-model="f.required" :disabled="@js(\App\Support\Forms::LOCKED).includes(f.key)">{{ __('admin.forms.required') }}</label>
                            <label class="flex min-h-11 items-center gap-2 font-semibold"><input type="checkbox" class="size-4 accent-[var(--brand)]" x-model="f.wide">{{ __('admin.forms.wide') }}</label>
                        </div>
                        <template x-if="f.key === 'department'">
                            <div>
                                <input type="hidden" :name="`fields[${i}][own_only]`" :value="f.own_only ? 1 : 0">
                                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" class="size-4 accent-[var(--brand)]" x-model="f.own_only">{{ __('admin.forms.own_departments') }}</label>
                                <span class="hint">{{ __('admin.forms.own_departments_hint') }}</span>
                            </div>
                        </template>
                        <div x-show="!f.builtin && f.type === 'select'" class="rounded-xl bg-soft p-3">
                            <fieldset class="flex flex-wrap gap-4 font-semibold">
                                <label class="flex items-center gap-2"><input type="radio" value="options" x-model="f.source" :name="`fields[${i}][source]`" class="accent-[var(--brand)]">{{ __('admin.forms.own_options') }}</label>
                                <label class="flex items-center gap-2"><input type="radio" value="departments" x-model="f.source" :name="`fields[${i}][source]`" class="accent-[var(--brand)]">{{ __('admin.forms.from_departments') }}</label>
                            </fieldset>
                            <div x-show="f.source === 'options'">
                                <template x-for="(o, j) in f.options" :key="o._id">
                                    <div class="mt-2 flex items-center gap-2">
                                        <input type="hidden" :name="`fields[${i}][options][${j}][key]`" :value="o.key">
                                        <input class="field" :name="`fields[${i}][options][${j}][name][el]`" x-model="o.name.el" placeholder="EL" aria-label="EL">
                                        <input class="field" :name="`fields[${i}][options][${j}][name][en]`" x-model="o.name.en" placeholder="EN" aria-label="EN">
                                        <button type="button" class="icon-btn flex-none" @click="f.options.splice(j, 1)" title="{{ __('ui.remove') }}" aria-label="{{ __('ui.remove') }}">{!! icon_svg('x', 'size-4') !!}</button>
                                    </div>
                                </template>
                                <button type="button" class="btn btn-sm mt-2" @click="addOption(f)">{!! icon_svg('plus', 'size-4') !!}{{ __('admin.forms.add_option') }}</button>
                            </div>
                        </div>
                    </div>
                </li>
            </template>
        </ul>
        <button type="button" class="btn btn-sm mt-3" @click="addField()">{!! icon_svg('plus', 'size-4') !!}{{ __('admin.forms.add_field') }}</button>

        <div class="mt-5 border-t border-line pt-4" role="group">
            <p class="label">{{ __('admin.forms.columns') }}</p>
            @foreach (\App\Support\Forms::COLUMNS as $column)
                <input type="hidden" name="columns[{{ $column }}]" :value="columns.{{ $column }} ? 1 : 0">
                <label class="me-5 inline-flex min-h-11 items-center gap-2 font-semibold"><input type="checkbox" class="size-4 accent-[var(--brand)]" x-model="columns.{{ $column }}">{{ __($column === 'product_code' ? 'ui.lines.code' : 'ui.lines.monthly') }}</label>
            @endforeach
        </div>
    </section>

    <section class="card">
        <h2 class="text-xl">{{ __('admin.forms.chain') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('admin.forms.chain_lead') }}</p>
        <ol class="mt-4 grid gap-3">
            <template x-for="(s, i) in steps" :key="s._id">
                <li class="grid gap-3 rounded-xl border border-line p-3">
                    <div class="flex items-center gap-2">
                        <span class="flex size-8 flex-none items-center justify-center rounded-full bg-header text-sm font-extrabold text-white dark:bg-brand dark:text-on-brand" x-text="i + 1"></span>
                        <span class="ms-auto"></span>
                        @include('admin.forms._move', ['list' => 'steps'])
                        <button type="button" class="icon-btn" @click="steps.splice(i, 1)" title="{{ __('ui.remove') }}" aria-label="{{ __('ui.remove') }}">{!! icon_svg('trash-2', 'size-4') !!}</button>
                    </div>
                    <input type="hidden" :name="`steps[${i}][key]`" :value="s.key">
                    <template x-for="c in s.categories" :key="c"><input type="hidden" :name="`steps[${i}][categories][]`" :value="c"></template>
                    @include('admin.forms._texts', ['label' => __('admin.forms.step_name'), 'name' => 'steps[${i}][name]', 'model' => 's.name'])
                    <div class="grid gap-3 sm:grid-cols-[2fr_1fr]">
                        <label><span class="label">{{ __('admin.forms.who_signs') }}</span>
                            <select class="field" :name="`steps[${i}][approver]`" x-model="s.approver">
                                <option value="department_lead">{{ __('admin.forms.approvers.department_lead') }}</option>
                                <optgroup label="{{ __('admin.forms.approvers.lead_group') }}">
                                    @foreach ($departments as $d)<option value="lead:{{ $d->key }}">{{ __('admin.forms.approvers.lead', ['department' => $d->label()]) }}</option>@endforeach
                                </optgroup>
                                <optgroup label="{{ __('admin.forms.approvers.department_group') }}">
                                    @foreach ($departments as $d)<option value="department:{{ $d->key }}">{{ __('admin.forms.approvers.department', ['department' => $d->label()]) }}</option>@endforeach
                                </optgroup>
                            </select>
                        </label>
                        <label><span class="label">{{ __('admin.forms.min_amount') }}</span><input class="field" inputmode="decimal" :name="`steps[${i}][min_amount]`" x-model="s.min_amount" placeholder="—"></label>
                    </div>
                </li>
            </template>
        </ol>
        <button type="button" class="btn btn-sm mt-3" @click="addStep()">{!! icon_svg('plus', 'size-4') !!}{{ __('admin.forms.add_step') }}</button>

        <div class="mt-5 grid gap-3 border-t border-line pt-4 sm:grid-cols-2">
            <label><span class="label">{{ __('admin.forms.handler.'.$type) }}</span>
                <select class="field" name="handler">
                    @foreach ($departments as $d)<option value="{{ $d->key }}" @selected($handler === $d->key)>{{ $d->label() }}</option>@endforeach
                </select>
                <span class="hint">{{ __('admin.forms.handler_hint.'.$type) }}</span>
            </label>
            <label><span class="label">{{ __('admin.forms.fallback') }}</span>
                <select class="field" name="fallback">
                    @foreach ($departments as $d)
                        <option value="department:{{ $d->key }}" @selected($fallback === 'department:'.$d->key)>{{ __('admin.forms.approvers.department', ['department' => $d->label()]) }}</option>
                        <option value="lead:{{ $d->key }}" @selected($fallback === 'lead:'.$d->key)>{{ __('admin.forms.approvers.lead', ['department' => $d->label()]) }}</option>
                    @endforeach
                </select>
                <span class="hint">{{ __('admin.forms.fallback_hint') }}</span>
            </label>
        </div>
    </section>

    <div class="flex flex-wrap gap-3">
        <button class="btn-primary">{!! icon_svg('check', 'size-4') !!}{{ __('ui.save') }}</button>
        <a class="btn" href="{{ route('requests.create', $type === 'reimbursement' ? ['type' => $type] : []) }}">{{ __('admin.forms.view_form') }}</a>
        <button class="btn-ghost ms-auto" form="reset-form">{{ __('admin.forms.reset') }}</button>
    </div>
</form>
<form id="reset-form" method="POST" action="{{ route('admin.forms.reset', $type) }}" onsubmit="return confirm(@js(__('admin.forms.confirm_reset')))">@csrf @method('DELETE')</form>
@endsection
