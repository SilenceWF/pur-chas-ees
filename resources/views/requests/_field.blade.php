{{-- One field of a form, as its definition says. --}}
@php
    use App\Support\Catalog;
    $key = $field['key'];
    $custom = ! $field['builtin'];
    $name = $custom ? "extra[$key]" : $key;
    $value = $custom
        ? old("extra.$key", collect($r->extra)->firstWhere('key', $key)['value'] ?? null)
        : old($key === 'department' ? 'department_id' : $key, match ($key) {
            'department' => $r->department_id,
            'needed_by' => $r->needed_by?->format('Y-m-d'),
            default => $r->{$key},
        });
    $required = $field['required'];
    $label = loc($field['label']).($required ? ' *' : '');
@endphp
@if ($field['type'] === 'checkbox')
    <div @class(['self-end', 'sm:col-span-2' => $field['wide']])>
        <label class="flex min-h-11 items-center gap-3 font-semibold"><input type="checkbox" name="{{ $name }}" value="1" class="size-5 accent-[var(--brand)]" @checked($value)>{{ $label }}</label>
        @if (loc($field['hint']))<span class="hint">{{ loc($field['hint']) }}</span>@endif
    </div>
@elseif ($key === 'department' && $departments->count() === 1)
    {{-- Filled in from the person's profile and locked. A disabled box sends nothing, hence the hidden value. --}}
    <label @class(['sm:col-span-2' => $field['wide']])>
        <span class="label">{{ loc($field['label']) }}</span>
        <input type="hidden" name="department_id" value="{{ $departments->first()->id }}">
        <span class="relative block">
            <input class="field cursor-not-allowed !bg-soft !text-muted pe-11" value="{{ $departments->first()->label() }}" disabled>
            <span class="pointer-events-none absolute inset-y-0 end-4 flex items-center text-muted">{!! icon_svg('lock', 'size-4') !!}</span>
        </span>
        @if (loc($field['hint']))<span class="hint">{{ loc($field['hint']) }}</span>@endif
    </label>
@else
    <label @class(['sm:col-span-2' => $field['wide']])>
        <span class="label">{{ $label }}</span>
        @if ($key === 'department')
            {{-- Only someone in several departments has a choice to make: among their own. --}}
            <select class="field" name="department_id" required>
                @foreach ($departments as $d)<option value="{{ $d->id }}" @selected((int) $value === $d->id)>{{ $d->label() }}</option>@endforeach
            </select>
        @elseif ($key === 'category')
            <select class="field" name="category" @required($required && Catalog::choices(Catalog::categories()))>
                <option value="">—</option>
                @foreach (Catalog::choices(Catalog::categories(), $r->category) as $c)
                    <option value="{{ $c['key'] }}" @selected($value === $c['key'])>{{ loc($c['name']) }}@isset($c['limit']) ({{ __('ui.request.limit', ['limit' => \App\Support\Money::format($c['limit'])]) }})@endisset</option>
                @endforeach
            </select>
        @elseif ($key === 'payment_method')
            <select class="field" name="payment_method" @required($required && Catalog::choices(Catalog::paymentMethods()))>
                <option value="">—</option>
                @foreach (Catalog::choices(Catalog::paymentMethods(), $r->payment_method) as $p)<option value="{{ $p['key'] }}" @selected($value === $p['key'])>{{ loc($p['name']) }}</option>@endforeach
            </select>
        @elseif ($key === 'supplier')
            <input class="field" name="supplier" value="{{ $value }}" list="suppliers" required maxlength="160">
            <datalist id="suppliers">@foreach ($suppliers as $s)<option value="{{ $s }}">@endforeach</datalist>
        @elseif ($field['type'] === 'select')
            <select class="field" name="{{ $name }}" @required($required)>
                <option value="">—</option>
                @if ($field['source'] === 'departments')
                    @foreach (\App\Models\Department::orderBy('sort_order')->get() as $d)<option value="{{ $d->id }}" @selected((string) $value === (string) $d->id)>{{ $d->label() }}</option>@endforeach
                @else
                    @foreach ($field['options'] as $o)<option value="{{ $o['key'] }}" @selected($value === $o['key'])>{{ loc($o['name']) }}</option>@endforeach
                @endif
            </select>
        @elseif ($field['type'] === 'textarea')
            <textarea class="field py-2" name="{{ $name }}" rows="3" maxlength="3000" @required($required)>{{ $value }}</textarea>
        @elseif ($field['type'] === 'date')
            <input class="field" type="date" name="{{ $name }}" value="{{ $value }}" @required($required)>
        @else
            <input class="field" name="{{ $name }}" value="{{ $value }}" maxlength="{{ $field['type'] === 'number' ? 20 : 255 }}" @if ($field['type'] === 'number') inputmode="decimal" @endif @required($required)>
        @endif
        @if (loc($field['hint']))<span class="hint">{{ loc($field['hint']) }}</span>@endif
    </label>
@endif
