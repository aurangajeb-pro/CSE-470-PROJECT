@extends('layouts.app')

@section('title', 'Payments')

@section('content')
<div class="rounded-lg border border-slate-200 bg-white p-6">
    <h1 class="text-xl font-bold text-slate-900">Simulated Payments &amp; Reviews (F10)</h1>
    <p class="mt-1 text-sm text-slate-600">All payments are simulated. Only administrator-approved payments count toward advance and order settlement.</p>

    <div class="mt-4 overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-2">ID</th>
                    <th class="px-3 py-2">Order</th>
                    <th class="px-3 py-2">Submitted By</th>
                    <th class="px-3 py-2">Method / Ref</th>
                    <th class="px-3 py-2">Amount (BDT)</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Reviewed By / Time</th>
                    <th class="px-3 py-2">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($payments as $p)
                    <tr>
                        <td class="px-3 py-2">#{{ $p->id }}</td>
                        <td class="px-3 py-2"><a href="{{ route('orders.show', $p->order_id) }}" class="text-emerald-700 hover:underline">Order #{{ $p->order_id }}</a></td>
                        <td class="px-3 py-2">{{ $p->submittedBy->name }}</td>
                        <td class="px-3 py-2">{{ $p->payment_method }} · {{ $p->reference }}</td>
                        <td class="px-3 py-2 font-semibold">{{ $p->amount_bdt }}</td>
                        <td class="px-3 py-2 uppercase">{{ $p->status->value }}</td>
                        <td class="px-3 py-2 text-xs">{{ $p->reviewedBy?->name ?? '—' }} {{ $p->reviewed_at ? '('. \App\Support\DhakaTime::format($p->reviewed_at) .')' : '' }}</td>
                        <td class="px-3 py-2 text-xs">
                            <div class="flex flex-wrap gap-2">
                                @if ($p->receipt)
                                    <a href="{{ route('receipts.show', $p->receipt->id) }}" class="rounded border border-slate-300 px-2 py-1">Receipt</a>
                                @endif
                                @if (auth()->user()->hasRole('admin') && $p->supervisedEvidence)
                                    <a href="{{ route('payments.evidence', $p) }}" class="rounded border border-slate-300 px-2 py-1">Evidence</a>
                                @endif
                                @if ($p->status === \App\Enums\PaymentStatus::Pending && auth()->user()->hasRole('admin'))
                                    <form method="POST" action="{{ route('payments.approve', $p->id) }}">@csrf<button type="submit" class="rounded bg-emerald-700 px-2 py-1 text-white">Approve</button></form>
                                    <form method="POST" action="{{ route('payments.reject', $p->id) }}">@csrf<button type="submit" class="rounded bg-rose-700 px-2 py-1 text-white">Reject</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $payments->links() }}</div>
</div>
@endsection
