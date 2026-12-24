<ul class="divide-y divide-line">
    @foreach ($items as $r)
        <li>
            <a href="{{ route('requests.show', $r) }}" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 hover:bg-soft">
                <span class="w-24 flex-none font-extrabold tabular-nums">{{ $r->code() }}</span>
                <span class="min-w-40 flex-1">
                    <span class="block font-semibold">{{ $r->supplier }}</span>
                    <span class="block text-sm text-muted">{{ $r->requester->name }}@if ($r->department) · {{ $r->department->label() }}@endif @if ($r->type === 'reimbursement') · {{ __('ui.types.reimbursement') }}@endif</span>
                </span>
                <span class="font-bold tabular-nums">{{ \App\Support\Money::format($r->total_gross) }}</span>
                <span>@include('partials.status')</span>
            </a>
        </li>
    @endforeach
</ul>
