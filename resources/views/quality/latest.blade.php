@if ($listing->batch->latestQualityInspection)
    @php $qi = $listing->batch->latestQualityInspection; @endphp
    <div class="rounded-lg border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold text-slate-900">Latest Quality Classification (F16)</h2>
        <p class="mt-1 text-xs text-amber-800">Note: Recorded by {{ $qi->recordedBy->name }} at {{ \App\Support\DhakaTime::format($qi->created_at) }}. Supplier declarations are not independent third-party certification.</p>
        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div><dt class="text-slate-500">Inspected Composition</dt><dd>{{ $qi->composition }}</dd></div>
            <div><dt class="text-slate-500">Inspected Colour</dt><dd>{{ $qi->color }}</dd></div>
            <div><dt class="text-slate-500">Fabric Type</dt><dd class="font-medium">{{ $qi->fabric_type }}</dd></div>
            <div><dt class="text-slate-500">Grade</dt><dd class="font-medium">{{ $qi->grade }}</dd></div>
            <div><dt class="text-slate-500">Condition</dt><dd class="font-medium">{{ $qi->condition }}</dd></div>
            <div><dt class="text-slate-500">Contamination</dt><dd>{{ $qi->contamination_notes ?? 'None noted' }}</dd></div>
        </dl>
    </div>
@endif
