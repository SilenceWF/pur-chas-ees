@if ($r->documents->isNotEmpty())
    <ul class="mt-3 text-sm">
        @foreach ($r->documents as $d)<li><a class="underline" href="{{ route('documents.show', $d) }}" target="_blank" rel="noopener">{{ $d->original_name }}</a> · {{ __('ui.documents.kinds.'.$d->kind) }}</li>@endforeach
    </ul>
@endif
