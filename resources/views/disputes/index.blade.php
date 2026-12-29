@extends('layouts.app')

@section('title', 'Disputes')

@section('content')
<div class="rounded-lg border border-slate-200 bg-white p-6">
    <h1 class="text-xl font-bold text-slate-900">Complaint &amp; Dispute Resolution (F20)</h1>
    <div class="mt-4 overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-2">Dispute</th>
                    <th class="px-3 py-2">Order</th>
                    <th class="px-3 py-2">Opened By</th>
                    <th class="px-3 py-2">Category</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Created (Dhaka)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($disputes as $d)
                    <tr>
                        <td class="px-3 py-2 font-medium"><a href="{{ route('disputes.show', $d->id) }}" class="text-emerald-700 hover:underline">#{{ $d->id }}</a></td>
                        <td class="px-3 py-2">Order #{{ $d->order_id }}</td>
                        <td class="px-3 py-2">{{ $d->openedBy->name }}</td>
                        <td class="px-3 py-2">{{ $d->category }}</td>
                        <td class="px-3 py-2 uppercase">{{ $d->status->value }}</td>
                        <td class="px-3 py-2">{{ \App\Support\DhakaTime::format($d->created_at) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $disputes->links() }}</div>
</div>
@endsection
