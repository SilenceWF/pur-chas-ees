{{-- Who signs, as small chips: the requester, each step, and for reimbursements back to the requester. --}}
<ol class="flex flex-wrap items-center gap-1.5 text-xs font-bold" aria-label="{{ __('ui.request.signatures') }}">
    <li class="tag">{{ __('ui.cards.you') }}</li>
    @foreach ($steps as $step)
        <li class="flex items-center gap-1.5"><span class="text-muted" aria-hidden="true">→</span><span class="tag !bg-brand-soft">{{ loc($step['name']) }}</span></li>
    @endforeach
    @if ($type === 'reimbursement')
        <li class="flex items-center gap-1.5"><span class="text-muted" aria-hidden="true">→</span><span class="tag">{{ __('ui.cards.back_to_you') }}</span></li>
    @endif
</ol>
