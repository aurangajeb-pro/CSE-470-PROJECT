@extends('layouts.app')

@section('title', 'Admin Business Verification')

@section('content')
<div class="rounded-lg border border-slate-200 bg-white p-6">
    <h1 class="text-xl font-bold text-slate-900">Business Verification Review (F14)</h1>

    <div class="mt-4 overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-2">User</th>
                    <th class="px-3 py-2">Business Name</th>
                    <th class="px-3 py-2">Document</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Decision</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($verifications as $v)
                    <tr>
                        <td class="px-3 py-2">{{ $v->user->name }} ({{ $v->user->roles->pluck('name')->join(', ') }})</td>
                        <td class="px-3 py-2">{{ $v->business_name }}</td>
                        <td class="px-3 py-2"><a href="{{ route('verification.document', $v->id) }}" class="text-emerald-700 underline">Private File</a></td>
                        <td class="px-3 py-2 uppercase">{{ $v->status->value }}</td>
                        <td class="px-3 py-2 text-xs">
                            @if ($v->status === \App\Enums\BusinessVerificationStatus::Pending)
                                <form method="POST" action="{{ route('verification.review', $v->id) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <input type="text" name="notes" placeholder="Review note" class="rounded border border-slate-300 px-2 py-1">
                                    <button type="submit" name="decision" value="approve" class="rounded bg-emerald-700 px-2.5 py-1 text-white">Approve</button>
                                    <button type="submit" name="decision" value="reject" class="rounded bg-rose-700 px-2.5 py-1 text-white">Reject</button>
                                </form>
                            @else
                                Reviewed by {{ $v->reviewedBy?->name ?? '—' }} ({{ \App\Support\DhakaTime::format($v->reviewed_at) }})
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $verifications->links() }}</div>
</div>
@endsection
