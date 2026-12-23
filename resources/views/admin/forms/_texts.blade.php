{{-- A text in both languages. $model is the Alpine expression, $name the form field (a JS template literal). --}}
<div class="grid gap-3 sm:grid-cols-2">
    @foreach (['el', 'en'] as $lang)
        <label><span class="label">{{ $label }} ({{ strtoupper($lang) }})</span><input class="field" :name="`{{ $name }}[{{ $lang }}]`" x-model="{{ $model }}.{{ $lang }}" maxlength="{{ $max ?? 80 }}"></label>
    @endforeach
</div>
