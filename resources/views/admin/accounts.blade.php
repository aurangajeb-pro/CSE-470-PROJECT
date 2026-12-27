@extends('layouts.app')

@section('title', 'Admin Accounts')

@section('content')
<div class="rounded-lg border border-slate-200 bg-white p-6">
    <h1 class="text-xl font-bold text-slate-900">Account Management (F14)</h1>
    <p class="mt-1 text-sm text-slate-600">Suspended accounts cannot log in or perform protected actions while preserving historical records.</p>

    <div class="mt-4 overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-2">ID</th>
                    <th class="px-3 py-2">Name / Email</th>
                    <th class="px-3 py-2">Roles</th>
                    <th class="px-3 py-2">Verified</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($users as $u)
                    <tr>
                        <td class="px-3 py-2">#{{ $u->id }}</td>
                        <td class="px-3 py-2">{{ $u->name }} <span class="block text-xs text-slate-500">{{ $u->email }}</span></td>
                        <td class="px-3 py-2 text-xs">{{ $u->roles->pluck('name')->join(', ') }}</td>
                        <td class="px-3 py-2 text-xs">{{ in_array($u->id, $verifiedUserIds, true) ? 'Verified' : 'No' }}</td>
                        <td class="px-3 py-2 uppercase">{{ $u->status->value }}</td>
                        <td class="px-3 py-2 text-xs">
                            @if ($u->id !== auth()->id())
                                <form method="POST" action="{{ route('admin.accounts.status', $u->id) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $u->isActive() ? 'suspended' : 'active' }}">
                                    <label>Reason <input name="reason" required maxlength="500"></label>
                                    <button type="submit" class="rounded border px-2.5 py-1 {{ $u->isActive() ? 'border-rose-300 text-rose-800' : 'border-emerald-300 text-emerald-800' }}">
                                        {{ $u->isActive() ? 'Suspend' : 'Activate' }}
                                    </button>
                                </form>
                            @endif
                            @unless ($u->hasRole('admin'))
                                <form method="POST" action="{{ route('admin.accounts.roles', $u) }}" class="mt-2">
                                    @csrf
                                    @foreach (\App\Enums\RoleName::selfAssignable() as $role)
                                        <label><input type="checkbox" name="roles[]" value="{{ $role }}" @checked($u->hasRole($role))> {{ str_replace('_', ' ', $role) }}</label>
                                    @endforeach
                                    <label>Reason <input name="reason" required maxlength="500"></label>
                                    <button type="submit">Save Business Roles</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>
    <h2 class="mt-6 font-semibold">Account Change History</h2>
    @forelse ($changes as $change)
        <p>Account #{{ $change->user_id }} · Admin #{{ $change->actor_id }} · {{ $change->type }} · {{ implode(', ', json_decode($change->previous, true)) }} → {{ implode(', ', json_decode($change->current, true)) }} · {{ $change->reason }} · {{ $change->created_at }}</p>
    @empty
        <p>No account changes for these users.</p>
    @endforelse
    {{ $changes->links() }}
</div>
@endsection
