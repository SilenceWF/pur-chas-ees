<fieldset class="mt-4">
    <legend class="label">{{ __('ui.request.fields.document_type') }}</legend>
    <div class="flex flex-wrap gap-4">
        @foreach (\App\Models\PurchaseRequest::DOCUMENT_TYPES as $t)
            <label class="flex min-h-11 items-center gap-2 font-semibold"><input type="radio" name="document_type" value="{{ $t }}" x-model="documentType" class="accent-[var(--brand)]">{{ __('ui.document_types.'.$t) }}</label>
        @endforeach
    </div>
    <span class="hint" x-text="documentType === 'invoice' ? @js(__('ui.request.invoice_hint')) : @js(__('ui.request.receipt_hint'))"></span>
</fieldset>
