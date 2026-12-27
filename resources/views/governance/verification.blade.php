@extends('layouts.app')

@section('title', 'Business Verification')

@section('content')
<div class="space-y-6">
    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h1 class="text-xl font-bold text-slate-900">Optional Business Identity Verification (F14)</h1>
        <p class="mt-1 text-sm text-slate-600">
            Current Status: <strong class="uppercase">{{ $status }}</strong>. Verification is optional for suppliers and bulk buyers (small-lot buyers do not need verification). A verified badge indicates submitted business documents were reviewed, not a guarantee of product safety.
        </p>

        @if (auth()->user()->hasAnyRole(['supplier', 'bulk_buyer']))
            <form method="POST" action="{{ route('verification.store') }}" enctype="multipart/form-data" class="mt-4 max-w-lg space-y-3 text-sm">
                @csrf
                <div>
                    <label class="block font-medium text-slate-700">Business Name</label>
                    <input type="text" name="business_name" value="{{ old('business_name', auth()->user()->business_name) }}" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Sample Business Document (PDF/PNG/JPG, stored privately)</label>
                    <input type="file" name="document" required class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">
                </div>
                <div>
                    <label class="block font-medium text-slate-700">Notes (Optional)</label>
                    <textarea name="notes" rows="2" class="mt-1 w-full rounded border border-slate-300 px-3 py-1.5">{{ old('notes') }}</textarea>
                </div>
                <button type="submit" class="rounded bg-emerald-700 px-4 py-2 font-semibold text-white">Submit Verification</button>
            </form>
        @endif
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold text-slate-900">Your Verification History</h2>
        <div class="mt-3 space-y-2 text-sm">
            @forelse ($verifications as $v)
                <div class="flex flex-wrap items-center justify-between gap-2 rounded border border-slate-200 p-3">
                    <div>
                        <p class="font-medium">{{ $v->business_name }} — <span class="uppercase">{{ $v->status->value }}</span></p>
                        <p class="text-xs text-slate-500">Submitted: {{ \App\Support\DhakaTime::format($v->created_at) }} · {{ $v->notes }}</p>
                    </div>
                    <a href="{{ route('verification.document', $v->id) }}" class="rounded border border-slate-300 px-3 py-1 text-xs">View Private Document</a>
                </div>
            @empty
                <p class="text-sm text-slate-500">No verification submissions yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
