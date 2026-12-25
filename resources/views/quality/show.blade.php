@extends('layouts.app')

@section('title', 'Quality Inspection — Batch #' . $batch->id)

@section('content')
<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="space-y-4 lg:col-span-2">
        <div class="rounded-lg border border-slate-200 bg-white p-6">
            <h1 class="text-xl font-bold text-slate-900">Quality Classification &amp; Inspection History — Batch #{{ $batch->id }} (F16)</h1>
            <p class="mt-1 text-xs text-amber-800">
                Disclaimer: Supplier-recorded quality declarations and inspection notes are platform records and do not represent independent third-party certification.
            </p>

            <div class="mt-4 space-y-3">
                @forelse ($batch->qualityInspections as $qi)
                    <div class="rounded border border-slate-200 p-4 text-sm">
                        <div class="flex justify-between text-xs text-slate-500">
                            <span>Recorded by: <strong>{{ $qi->recordedBy->name }}</strong></span>
                            <span>{{ \App\Support\DhakaTime::format($qi->created_at) }}</span>
                        </div>
                        <dl class="mt-2 grid grid-cols-2 gap-2 text-xs sm:grid-cols-5">
                            <div><dt class="text-slate-500">Composition</dt><dd class="font-medium">{{ $qi->composition }}</dd></div>
                            <div><dt class="text-slate-500">Fabric Type</dt><dd class="font-medium">{{ $qi->fabric_type }}</dd></div>
                            <div><dt class="text-slate-500">Color</dt><dd class="font-medium">{{ $qi->color }}</dd></div>
                            <div><dt class="text-slate-500">Condition</dt><dd class="font-medium">{{ $qi->condition }}</dd></div>
                            <div><dt class="text-slate-500">Grade</dt><dd class="font-bold">{{ $qi->grade }}</dd></div>
                        </dl>
                        @if ($qi->contamination_notes)
                            <p class="mt-2 text-xs text-slate-600">Contamination / Trim Notes: {{ $qi->contamination_notes }}</p>
                        @endif
                        @if ($qi->inspection_notes)
                            <p class="mt-1 text-xs text-slate-600">Inspection Notes: {{ $qi->inspection_notes }}</p>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No quality inspections recorded for this batch yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold text-slate-900">Record Quality Inspection</h2>
        @auth
            @if (auth()->id() === $batch->supplier_id || auth()->user()->hasRole('admin'))
                <form method="POST" action="{{ route('quality.store', $batch->id) }}" class="mt-4 space-y-3 text-sm">
                    @csrf
                    <input type="text" name="composition" value="{{ old('composition', $batch->composition) }}" placeholder="Composition" required class="w-full rounded border border-slate-300 px-3 py-1.5">
                    <input type="text" name="fabric_type" value="{{ old('fabric_type') }}" placeholder="Fabric Type (e.g. Single Jersey)" required class="w-full rounded border border-slate-300 px-3 py-1.5">
                    <input type="text" name="color" value="{{ old('color', $batch->color) }}" placeholder="Color" required class="w-full rounded border border-slate-300 px-3 py-1.5">
                    <input type="text" name="condition" value="{{ old('condition', $batch->condition) }}" placeholder="Condition" required class="w-full rounded border border-slate-300 px-3 py-1.5">
                    <input type="text" name="grade" value="{{ old('grade') }}" placeholder="Grade (e.g. Grade A)" required class="w-full rounded border border-slate-300 px-3 py-1.5">
                    <textarea name="contamination_notes" rows="2" placeholder="Contamination or trim presence" class="w-full rounded border border-slate-300 px-3 py-1.5">{{ old('contamination_notes') }}</textarea>
                    <textarea name="inspection_notes" rows="2" placeholder="Inspection notes" class="w-full rounded border border-slate-300 px-3 py-1.5">{{ old('inspection_notes') }}</textarea>
                    <button type="submit" class="w-full rounded bg-emerald-700 px-4 py-2 font-semibold text-white">Save Inspection</button>
                </form>
            @else
                <p class="mt-2 text-xs text-slate-600">Only the batch owner or administrator can record inspections.</p>
            @endif
        @endauth
    </div>
</div>
@endsection
