<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'JhutLedgerBD') — JhutLedgerBD</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white print:hidden">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
            <div class="flex items-center gap-6">
                <a href="{{ route('home') }}" class="text-lg font-bold tracking-tight text-emerald-800">
                    JhutLedgerBD
                </a>
                <nav class="flex flex-wrap items-center gap-3 text-sm font-medium text-slate-700">
                    @auth
                        <a href="{{ route('dashboard') }}" class="rounded px-2 py-1 hover:bg-slate-100">Dashboard</a>
                        <a href="{{ route('rfqs.index') }}" class="rounded px-2 py-1 hover:bg-slate-100">RFQs</a>
                        <a href="{{ route('verification.index') }}" class="rounded px-2 py-1 hover:bg-slate-100">Verification</a>
                        @if(auth()->user()->hasRole('admin'))
                            <a href="{{ route('admin.accounts') }}" class="rounded bg-amber-50 px-2 py-1 text-amber-900 hover:bg-amber-100">Admin Accounts</a>
                        @endif
                    @endauth
                </nav>
            </div>
            <div class="flex items-center gap-3 text-sm">
                @auth
                    <span class="text-slate-600">
                        {{ auth()->user()->name }}
                        <span class="text-xs text-slate-400">({{ auth()->user()->roles->pluck('name')->join(', ') }})</span>
                    </span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded border border-slate-300 px-3 py-1 text-slate-700 hover:bg-slate-100">
                            Sign out
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="rounded border border-slate-300 px-3 py-1 text-slate-700 hover:bg-slate-100">Log in</a>
                    <a href="{{ route('register') }}" class="rounded bg-emerald-700 px-3 py-1 text-white hover:bg-emerald-800">Register</a>
                @endauth
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        @if (session('success'))
            <div class="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-4 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <p class="font-semibold">Please check the following:</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
