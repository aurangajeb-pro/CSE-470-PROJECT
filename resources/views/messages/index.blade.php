@extends('layouts.app')

@section('title', 'Messages')

@section('content')
<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="rounded-lg border border-slate-200 bg-white p-4">
        <h1 class="text-lg font-bold text-slate-900">Conversations (F18)</h1>
        <div class="mt-3 space-y-2 text-sm">
            @forelse ($conversations as $conv)
                <a href="{{ route('messages.show', $conv->id) }}"
                    class="block rounded border p-3 {{ $activeConversation?->id === $conv->id ? 'border-emerald-500 bg-emerald-50' : 'border-slate-200 hover:bg-slate-50' }}">
                    <p class="font-semibold">
                        {{ auth()->id() === $conv->buyer_id ? $conv->supplier->name : $conv->buyer->name }}
                    </p>
                    <p class="text-xs text-slate-500">
                        @if ($conv->rfq_id) RFQ #{{ $conv->rfq_id }} @endif
                        @if ($conv->order_id) · Order #{{ $conv->order_id }} @endif
                        @if ($conv->listing) · {{ $conv->listing->batch->material_type }} @endif
                    </p>
                </a>
            @empty
                <p class="text-xs text-slate-500">No conversations yet.</p>
            @endforelse
            {{ $conversations->links() }}
        </div>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-6 lg:col-span-2">
        @if ($activeConversation === null)
            <p class="text-sm text-slate-600">Select a conversation to view messages and formal quotation cards.</p>
        @else
            <div class="border-b border-slate-100 pb-3">
                <h2 class="text-lg font-semibold text-slate-900">
                    Thread #{{ $activeConversation->id }}: {{ $activeConversation->buyer->name }} &harr; {{ $activeConversation->supplier->name }}
                </h2>
                <p class="text-xs text-slate-500">
                    @if ($activeConversation->rfq_id)
                        <a href="{{ route('rfqs.show', $activeConversation->rfq_id) }}" class="text-emerald-700 underline">View RFQ #{{ $activeConversation->rfq_id }}</a>
                    @endif
                    @if ($activeConversation->order_id)
                        · <a href="{{ route('orders.show', $activeConversation->order_id) }}" class="text-emerald-700 underline">View Order #{{ $activeConversation->order_id }}</a>
                    @endif
                </p>
            </div>

            <div class="mt-4 space-y-3">
                @foreach ($timeline as $entry)
                    @if ($entry['kind'] === 'quotation')
                        @php $q = $entry['record']; @endphp
                        <div class="rounded border border-emerald-200 bg-emerald-50 p-3 text-xs">
                            <p class="font-semibold text-emerald-900">
                                Formal Quotation Card (Rev {{ $q->revision }}) — {{ strtoupper($q->status->value) }}
                            </p>
                            <p class="mt-1 text-slate-700">
                                Qty: {{ $q->quantity }} kg @ BDT {{ $q->unit_price_bdt }}/kg · Delivery: BDT {{ $q->delivery_charge_bdt }} ·
                                Total: BDT {{ $q->totalBdt() }} · {{ $q->payment_terms->value }} · {{ $q->planned_shipment_count }} shipment(s)
                            </p>
                            <p class="mt-1 text-slate-500">{{ \App\Support\DhakaTime::format($q->created_at) }}</p>
                            <p class="mt-1">Expires {{ \App\Support\DhakaTime::format($q->expires_at) }} (Dhaka). {{ $q->delivery_terms }}</p>
                            @if ($activeConversation->rfq->status === \App\Enums\RfqStatus::Open
                                && now()->lt($activeConversation->rfq->expires_at) && ! $q->isExpired())
                                @if ($q->status === \App\Enums\QuotationStatus::Pending)
                                    @can('respond', [$activeConversation->rfq, $q])
                                        <form method="POST" action="{{ route('quotations.accept', $q) }}" class="mt-2">
                                            @csrf
                                            <button type="submit">Accept Formal Offer</button>
                                        </form>
                                        <form method="POST" action="{{ route('quotations.reject', $q) }}">
                                            @csrf
                                            <button type="submit">Reject Formal Offer</button>
                                        </form>
                                    @endcan
                                @elseif ($q->status === \App\Enums\QuotationStatus::Accepted)
                                    @if (auth()->id() === $activeConversation->rfq->buyer_id && auth()->user()->hasRole('bulk_buyer'))
                                        <form method="POST" action="{{ route('quotations.checkout', $q) }}" class="mt-2">
                                            @csrf
                                            <button type="submit">Confirm Purchase &amp; Reserve Stock</button>
                                        </form>
                                    @endif
                                @endif
                            @endif
                        </div>
                    @else
                        @php $m = $entry['record']; @endphp
                        <div class="rounded border border-slate-200 p-3 text-sm {{ $m->sender_id === auth()->id() ? 'bg-slate-50' : 'bg-white' }}">
                            <div class="flex justify-between text-xs text-slate-500">
                                <span class="font-semibold text-slate-700">{{ $m->sender->name }}</span>
                                <span>{{ \App\Support\DhakaTime::format($m->created_at) }}</span>
                            </div>
                            <p class="mt-1 text-slate-800">{{ $m->body }}</p>
                        </div>
                    @endif
                @endforeach
            </div>

            {{ $messages->links() }}

            <form method="POST" action="{{ route('messages.send', $activeConversation->id) }}" class="mt-4 flex gap-2 border-t border-slate-100 pt-4">
                @csrf
                <input type="text" name="body" placeholder="Write a message..." required class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                <button type="submit" class="rounded bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Send</button>
            </form>
            @if ($activeConversation->rfq !== null)
                @can('revise', $activeConversation->rfq)
                    @if ($activeConversation->rfq->status === \App\Enums\RfqStatus::Open
                        && now()->lt($activeConversation->rfq->expires_at)
                        && ! $activeConversation->rfq->quotations->contains(fn ($quote) => $quote->accepted_at !== null))
                        <details class="mt-4">
                            <summary>Revise Formal Offer</summary>
                            @include('rfqs.revision-form', ['rfq' => $activeConversation->rfq])
                        </details>
                    @elseif ($activeConversation->buyer_id === auth()->id() && auth()->user()->hasRole('bulk_buyer')
                        && $activeConversation->order_id === null && $activeConversation->listing?->isAvailableForTrade()
                        && ($activeConversation->rfq->status !== \App\Enums\RfqStatus::Open
                            || now()->gte($activeConversation->rfq->expires_at)
                            || $activeConversation->rfq->quotations->contains(fn ($quote) => $quote->accepted_at !== null && $quote->isExpired())))
                        <form method="POST" action="{{ route('messages.start-listing', $activeConversation->listing) }}" class="mt-4">
                            @csrf
                            <button type="submit">Start a Fresh RFQ</button>
                        </form>
                    @endif
                @endcan
            @elseif ($activeConversation->order_id === null && $activeConversation->buyer_id === auth()->id()
                && auth()->user()->hasRole('bulk_buyer') && $activeConversation->listing?->channel === \App\Enums\Channel::B2b
                && $activeConversation->listing->isAvailableForTrade())
                <details class="mt-4">
                    <summary>Submit Initial Formal Offer</summary>
                    @include('rfqs.initial-offer', ['listing' => $activeConversation->listing, 'conversationId' => $activeConversation->id])
                </details>
            @endif
        @endif
    </div>
</div>
@endsection
