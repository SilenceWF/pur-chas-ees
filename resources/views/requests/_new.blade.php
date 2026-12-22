<div class="flex flex-wrap gap-2">
    <a class="btn-primary" href="{{ route('requests.create') }}">{!! icon_svg('shopping-cart', 'size-4') !!}{{ __('ui.request.new_purchase') }}</a>
    <a class="btn" href="{{ route('requests.create', ['type' => 'reimbursement']) }}">{!! icon_svg('receipt-text', 'size-4') !!}{{ __('ui.request.new_reimbursement') }}</a>
</div>
