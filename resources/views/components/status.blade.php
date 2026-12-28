@props(['value'])
@php
    $tone = match (str_replace(' ', '_', (string) $value)) {
        'active', 'approved', 'accepted', 'completed', 'delivered', 'resolved', 'visible', 'received', 'paid', 'verified', 'consumed' => 'good',
        'pending', 'open', 'requested', 'under_review', 'reserved', 'unpaid', 'partially_paid', 'refund_due', 'refund_pending' => 'wait',
        'confirmed', 'processing', 'shipped', 'dispatched', 'in_transit', 'converted', 'partially_dispatched', 'partially_delivered' => 'move',
        'rejected', 'cancelled', 'suspended', 'overdue' => 'stop',
        default => 'idle',
    };
@endphp
<span {{ $attributes->class(['badge', 'badge-'.$tone]) }}><span>{{ str_replace('_', ' ', (string) $value) }}</span></span>
