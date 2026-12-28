@extends('layouts.app')

@section('title', 'Dispute #' . $dispute->id)

@section('content')
<div class="space-y-6">
    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-xl font-bold text-slate-900">Dispute #{{ $dispute->id }} — Order #{{ $dispute->order_id }}</h1>
            <span class="rounded bg-slate-100 px-3 py-1 text-xs font-semibold uppercase">{{ $dispute->status->value }}</span>
        </div>
        <p class="mt-1 text-sm text-slate-600">Category: {{ $dispute->category }} · Opened by {{ $dispute->openedBy->name }}</p>
        <p class="mt-3 text-sm text-slate-800">{{ $dispute->description }}</p>
        @if ($dispute->supporting_details)
            <p class="mt-2 text-xs text-slate-600">Supporting Details: {{ $dispute->supporting_details }}</p>
        @endif
        @if ($dispute->resolution)
            <div class="mt-4 rounded border border-emerald-200 bg-emerald-50 p-3 text-sm">
                <p class="font-semibold text-emerald-900">Administrator Resolution (Closed {{ \App\Support\DhakaTime::format($dispute->closed_at) }}):</p>
                <p class="mt-1">{{ $dispute->resolution }}</p>
            </div>
        @endif
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold text-slate-900">Case Update History</h2>
        <div class="mt-3 space-y-2 text-sm">
            @foreach ($dispute->updates as $u)
                <div class="rounded border border-slate-200 p-3">
                    <p class="text-xs text-slate-500">{{ $u->actor->name }} · Status: {{ $u->status->value }} · {{ \App\Support\DhakaTime::format($u->created_at) }}</p>
                    <p class="mt-1">{{ $u->notes }}</p>
                </div>
            @endforeach
        </div>

        @if (! in_array($dispute->status, [\App\Enums\DisputeStatus::Resolved, \App\Enums\DisputeStatus::Rejected], true))
            <form method="POST" action="{{ route('disputes.update', $dispute->id) }}" class="mt-4 space-y-3 border-t border-slate-100 pt-4 text-sm">
                @csrf
                @if (auth()->user()->hasRole('admin'))
                    <div>
                        <label class="block font-medium text-slate-700">New Status</label>
                        <select name="status" class="mt-1 rounded border border-slate-300 px-3 py-1.5">
                            <option value="">Add note without changing status</option>
                            @if ($dispute->status === \App\Enums\DisputeStatus::Open)
                                <option value="under_review">Under review</option>
                            @else
                                <option value="resolved">Resolved</option>
                                <option value="rejected">Rejected</option>
                            @endif
                        </select>
                    </div>
                    <div>
                        <label class="block font-medium text-slate-700">Resolution (Required when closing as resolved/rejected)</label>
                        <textarea name="resolution" rows="2" class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5"></textarea>
                    </div>
                @endif
                <div>
                    <label class="block font-medium text-slate-700">Case Update Notes</label>
                    <textarea name="notes" rows="2" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5"></textarea>
                </div>
                <button type="submit" class="rounded bg-slate-800 px-4 py-2 font-semibold text-white">Post Update</button>
            </form>
        @endif
    </div>
</div>
@endsection
