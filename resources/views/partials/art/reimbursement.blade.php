{{-- Original drawing: a receipt on the way out, the money on its way back to the wallet. --}}
<svg viewBox="0 0 320 180" class="{{ $class ?? 'w-full' }}" role="img" aria-hidden="true">
    <rect width="320" height="180" rx="16" class="fill-brand-soft"/>
    <circle cx="44" cy="30" r="46" class="fill-brand opacity-15"/>
    <circle cx="292" cy="160" r="56" class="fill-brand opacity-10"/>
    <ellipse cx="164" cy="158" rx="130" ry="9" class="fill-header opacity-15"/>
    {{-- Receipt --}}
    <path d="M46 26h78v126l-9.75-8-9.75 8-9.75-8-9.75 8-9.75-8-9.75 8-9.75-8-9.75 8z" class="fill-surface stroke-ink" stroke-width="3" stroke-linejoin="round"/>
    <rect x="62" y="40" width="46" height="7" rx="3.5" class="fill-header"/>
    @foreach ([60, 74, 88] as $y)
        <rect x="58" y="{{ $y }}" width="32" height="5" rx="2.5" class="fill-ink opacity-25"/>
        <rect x="98" y="{{ $y }}" width="14" height="5" rx="2.5" class="fill-ink opacity-45"/>
    @endforeach
    <path d="M58 104h54" fill="none" class="stroke-ink opacity-40" stroke-width="2" stroke-dasharray="4 4"/>
    <rect x="58" y="112" width="22" height="8" rx="4" class="fill-header"/>
    <rect x="90" y="112" width="22" height="8" rx="4" class="fill-brand"/>
    {{-- The way back --}}
    <path d="M132 62C152 26 208 24 232 62" fill="none" class="stroke-ink" stroke-width="3.5" stroke-linecap="round" stroke-dasharray="2 10"/>
    <path d="M222 58l12 8 3-15" fill="none" class="stroke-ink" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
    {{-- Coins and wallet --}}
    <g class="stroke-ink" stroke-width="3">
        <circle cx="206" cy="82" r="17" class="fill-surface"/>
        <circle cx="236" cy="74" r="20" class="fill-brand"/>
        <rect x="170" y="88" width="108" height="66" rx="12" class="fill-header"/>
        <path d="M278 106h-30a14 14 0 000 28h30z" class="fill-brand"/>
    </g>
    <circle cx="249" cy="120" r="5" fill="#fff"/>
    <path d="M243 67.5a8.5 8.5 0 100 13M228 72h11M228 77h11" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round"/>
    <path d="M186 102h44" fill="none" stroke="#fff" opacity="0.45" stroke-width="3" stroke-linecap="round"/>
</svg>
