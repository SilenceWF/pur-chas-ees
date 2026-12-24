{{-- Original drawing: an order list being approved, and the parcel that follows. Colours follow the company's. --}}
<svg viewBox="0 0 320 180" class="{{ $class ?? 'w-full' }}" role="img" aria-hidden="true">
    <rect width="320" height="180" rx="16" class="fill-brand-soft"/>
    <circle cx="276" cy="34" r="46" class="fill-brand opacity-15"/>
    <circle cx="36" cy="168" r="54" class="fill-brand opacity-10"/>
    <ellipse cx="170" cy="158" rx="130" ry="9" class="fill-header opacity-15"/>
    {{-- Clipboard --}}
    <rect x="52" y="28" width="104" height="128" rx="10" class="fill-surface stroke-ink" stroke-width="3"/>
    <rect x="80" y="18" width="48" height="20" rx="6" class="fill-header"/>
    <circle cx="104" cy="28" r="4" class="fill-surface"/>
    @foreach ([58, 86, 114] as $y)
        <rect x="66" y="{{ $y }}" width="16" height="16" rx="4" class="fill-brand-soft stroke-brand" stroke-width="2"/>
        <path d="M70 {{ $y + 8 }}l3.5 3.5 6-7" fill="none" class="stroke-brand" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
        <rect x="90" y="{{ $y + 2 }}" width="52" height="5" rx="2.5" class="fill-ink opacity-70"/>
        <rect x="90" y="{{ $y + 11 }}" width="34" height="4" rx="2" class="fill-ink opacity-25"/>
    @endforeach
    <rect x="66" y="140" width="76" height="6" rx="3" class="fill-brand"/>
    {{-- Parcel --}}
    <path d="M186 92l44-20 44 20v46l-44 20-44-20z" class="fill-brand stroke-ink" stroke-width="3" stroke-linejoin="round"/>
    <path d="M186 92l44 20 44-20M230 112v46" fill="none" class="stroke-ink" stroke-width="3" stroke-linejoin="round"/>
    <path d="M208 82l44 20v17l-9-5-9 8v-17l-44-20z" class="fill-surface opacity-80"/>
    {{-- Approval seal --}}
    <circle cx="164" cy="56" r="22" class="fill-header stroke-surface" stroke-width="4"/>
    <path d="M154 56l7 7 13-14" fill="none" stroke="#fff" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round"/>
    <path d="M196 44h14M192 30l10-8M262 62l8-4" fill="none" class="stroke-brand" stroke-width="3" stroke-linecap="round"/>
</svg>
