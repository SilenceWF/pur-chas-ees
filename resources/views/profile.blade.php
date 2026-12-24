@extends('layouts.app', ['title' => __('ui.nav.profile')])

@section('content')
<h1 class="text-3xl sm:text-4xl">{{ __('ui.nav.profile') }}</h1>
<section class="card mt-6 max-w-xl">
    <h2 class="text-xl">{{ __('ui.profile.substitute') }}</h2>
    <p class="mt-1 text-muted">{{ __('ui.profile.substitute_lead') }}</p>
    <form method="POST" action="{{ route('profile.substitute') }}" class="mt-4 grid gap-3">
        @csrf @method('PUT')
        <label><span class="label">{{ __('ui.profile.who') }}</span>
            <select class="field" name="substitute_id">
                <option value="">—</option>
                @foreach ($people as $p)<option value="{{ $p->id }}" @selected((int) old('substitute_id', $user->substitute_id) === $p->id)>{{ $p->name }}</option>@endforeach
            </select>
        </label>
        <label><span class="label">{{ __('ui.profile.until') }}</span><input class="field" type="date" name="substitute_until" value="{{ old('substitute_until', $user->substitute_until?->format('Y-m-d')) }}"></label>
        <div><button class="btn-primary">{{ __('ui.save') }}</button></div>
    </form>
</section>
<section class="card mt-6 max-w-xl">
    <h2 class="text-xl">{{ __('ui.privacy.title') }}</h2>
    <p class="mt-1 text-muted">{{ __('ui.privacy.download_lead') }}</p>
    <div class="mt-3 flex flex-wrap gap-2">
        <a class="btn" href="{{ route('me.data') }}">{{ __('ui.privacy.download') }}</a>
        <a class="btn-ghost" href="{{ route('privacy') }}">{{ __('ui.privacy.notice') }}</a>
    </div>
</section>
@endsection
