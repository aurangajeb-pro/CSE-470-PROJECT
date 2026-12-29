@extends('layouts.app')

@section('title', 'Notifications')

@section('content')
<div class="panel p-6">
    <div class="flex flex-wrap items-center justify-between">
        <h1 class="text-xl font-bold text-slate-900">Notifications</h1>
        <form method="POST" action="{{ route('notifications.read-all') }}">
            @csrf
            <button type="submit" class="rounded border border-slate-300 px-3 py-1.5 text-xs font-medium hover:bg-slate-50">Mark All Read</button>
        </form>
    </div>

    <div class="mt-4 space-y-2">
        @forelse ($notifications as $notification)
            <div class="flex flex-wrap items-center justify-between gap-2 rounded border p-3 text-sm {{ $notification->read_at === null ? 'border-emerald-300 bg-emerald-50' : 'border-slate-200 bg-white' }}">
                <div>
                    <p class="font-medium">{{ $notification->data['message'] ?? $notification->type }}</p>
                    <p class="text-xs text-slate-500">
                        @if ($notification->read_at === null)
                            <span class="font-semibold text-emerald-800">Unread</span> ·
                        @endif
                        {{ $notification->type }} · {{ \App\Support\DhakaTime::format($notification->created_at) }}
                        @if (!empty($notification->data['url']))
                            · <a href="{{ $notification->data['url'] }}" class="text-emerald-700 underline">Open</a>
                        @endif
                    </p>
                </div>
                @if ($notification->read_at === null)
                    <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                        @csrf
                        <button type="submit" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs">Mark Read</button>
                    </form>
                @else
                    <span class="text-xs text-slate-400">Read</span>
                @endif
            </div>
        @empty
            <p class="text-sm text-slate-600">No notifications yet.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $notifications->links() }}</div>
</div>
@endsection
