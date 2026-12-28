@extends('layouts.app')

@section('title', 'Ratings & Reviews')

@section('content')
<div class="rounded-lg border border-slate-200 bg-white p-6">
    <h1 class="text-xl font-bold text-slate-900">Ratings &amp; Reviews (F19)</h1>
    <p class="mt-1 text-sm text-slate-600">Reviews are linked to completed order items. Moderation retains original review text and ratings.</p>

    <div class="mt-4 space-y-3">
        @forelse ($reviews as $r)
            <div class="rounded border border-slate-200 p-4 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-semibold">
                        {{ $r->supplier->business_name ?? $r->supplier->name }}
                        @if (in_array(auth()->id(), [$r->buyer_id, $r->supplier_id], true) || auth()->user()->hasRole('admin'))
                            · Order #{{ $r->orderItem->order_id }}
                        @endif
                    </p>
                    <span class="rounded bg-slate-100 px-2 py-0.5 text-xs uppercase">{{ $r->moderation_status->value }}</span>
                </div>
                <p class="mt-1 text-xs text-slate-600">Supplier Rating: {{ $r->supplier_rating }}/5 · Material Rating: {{ $r->material_rating }}/5</p>
                <p class="mt-2 text-slate-800">{{ $r->body }}</p>
                @if ($r->moderation_reason && auth()->user()->hasRole('admin'))
                    <p class="mt-1 text-xs text-amber-800">Moderation note: {{ $r->moderation_reason }}</p>
                @endif

                @if (auth()->user()->hasRole('admin'))
                    @if ($history->has($r->id))
                        <details class="mt-2">
                            <summary>Moderation history</summary>
                            @foreach ($history->get($r->id) as $event)
                                <p>{{ $event->created_at }} · Admin #{{ $event->actor_id }} · {{ $event->status }} · {{ $event->reason }}</p>
                            @endforeach
                        </details>
                    @endif
                    <form method="POST" action="{{ route('reviews.moderate', $r->id) }}" class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                        @csrf
                        <select name="moderation_status" class="rounded border border-slate-300 px-2 py-1">
                            <option value="visible" @selected($r->moderation_status->value === 'visible')>visible</option>
                            <option value="hidden" @selected($r->moderation_status->value === 'hidden')>hidden</option>
                        </select>
                        <input type="text" name="moderation_reason" value="{{ $r->moderation_reason }}" placeholder="Moderation reason" required class="w-64 rounded border border-slate-300 px-2 py-1">
                        <button type="submit" class="rounded bg-slate-800 px-3 py-1 text-white">Update Moderation</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="text-sm text-slate-500">No reviews found.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $reviews->links() }}</div>
</div>
@endsection
