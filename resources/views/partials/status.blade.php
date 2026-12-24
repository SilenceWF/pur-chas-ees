<span @class(['tag',
    '!bg-ok/15 !text-ok' => in_array($r->status, ['approved', 'ordered', 'received', 'closed', 'paid']),
    '!bg-bad/15 !text-bad' => in_array($r->status, ['rejected', 'cancelled']),
    '!bg-warn/15 !text-warn' => in_array($r->status, ['returned', 'withdrawn']),
    '!bg-brand-soft' => $r->status === 'in_approval',
])>{{ __('ui.status.'.$r->status) }}@if ($r->status === 'in_approval' && $r->step()) · {{ loc($r->step()['name']) }}@endif</span>
