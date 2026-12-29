@php
    $user = auth()->user();
    // A link appears only when its feature is installed and the user has one of its roles.
    $menu = [
        'Marketplace' => [
            ['catalog.index', 'Catalog'], ['wholesale.index', 'Wholesale (B2B)'], ['small-lots.index', 'Small lots (B2C)'],
        ],
        'My stock' => [
            ['supplier.batches.index', 'Batches & listings', ['supplier']], ['inventory.index', 'Inventory', ['supplier']], ['pricing.index', 'Pricing & trends', []],
        ],
        'Trade' => [
            ['rfqs.index', 'RFQs', ['bulk_buyer', 'supplier', 'admin']], ['quotations.compare', 'Compare offers', ['bulk_buyer']], ['orders.index', 'Orders', []],
        ],
        'Money' => [
            ['payments.index', 'Payments', []], ['ledger.index', 'Ledger', []], ['reports.sales', 'Sales report', ['supplier', 'admin']],
            ['analytics.recirculation', 'Recirculation', ['supplier', 'admin']],
        ],
        'Support' => [
            ['messages.index', 'Messages', []], ['notifications.index', 'Notifications', []], ['reviews.index', 'Reviews', []],
            ['disputes.index', 'Disputes', []], ['verification.index', 'Verification', []],
        ],
        'Administration' => [
            ['admin.accounts', 'Accounts', ['admin']], ['admin.exceptions', 'Exceptions', ['admin']],
        ],
    ];
    $canSee = fn (array $link): bool => Route::has($link[0])
        && (! isset($link[2]) || ($user && ($link[2] === [] || $user->hasAnyRole($link[2]))));
    $isCurrent = fn (string $name): bool => request()->routeIs($name) || request()->routeIs(Str::beforeLast($name, '.').'.*') && ! str_starts_with($name, 'admin.') && ! str_starts_with($name, 'quotations.');
@endphp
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
    <a href="#content" class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-50 focus:rounded focus:bg-white focus:px-4 focus:py-2">Skip to content</a>

    @auth
        <header class="flex items-center justify-between gap-3 bg-emerald-900 px-4 py-3 text-white lg:hidden print:hidden">
            <a href="{{ route('home') }}" class="text-lg font-extrabold tracking-tight">JhutLedger<span class="text-thread">BD</span></a>
            <button id="menu-button" type="button" aria-expanded="false" aria-controls="side-menu" class="min-h-11 rounded border border-white/40 px-4 text-sm font-semibold">Menu</button>
        </header>

        <aside id="side-menu" class="hidden bg-emerald-900 text-white lg:fixed lg:inset-y-0 lg:left-0 lg:flex lg:w-60 lg:flex-col print:hidden">
            <a href="{{ route('home') }}" class="hidden px-6 pb-3 pt-5 text-xl font-extrabold tracking-tight lg:block">JhutLedger<span class="text-thread">BD</span></a>
            <nav aria-label="Main" class="flex-1 overflow-y-auto px-3 pb-4 pt-2 lg:pt-0">
                <a href="{{ route('dashboard') }}" class="side-link" @if(request()->routeIs('dashboard')) aria-current="page" @endif>Dashboard</a>
                @foreach ($menu as $group => $links)
                    @php($links = array_filter($links, $canSee))
                    @if ($links)
                        <p class="px-3 pb-0.5 pt-3 text-xs font-semibold text-emerald-100/70">{{ $group }}</p>
                        @foreach ($links as $link)
                            <a href="{{ route($link[0]) }}" class="side-link" @if($isCurrent($link[0])) aria-current="page" @endif>{{ $link[1] }}</a>
                        @endforeach
                    @endif
                @endforeach
            </nav>
            <div class="border-t border-white/15 px-6 py-3 text-sm">
                <p class="truncate font-semibold">{{ $user->name }}</p>
                <p class="text-xs text-emerald-100/80">{{ $user->roles->pluck('name')->map(fn ($role) => str_replace('_', ' ', $role))->join(', ') }}</p>
                <div class="mt-2 flex gap-2">
                    @if (Route::has('profile.show'))
                        <a href="{{ route('profile.show') }}" class="flex min-h-9 flex-1 items-center justify-center rounded border border-white/30 text-xs font-semibold hover:bg-white/10">Account</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}" class="flex-1">
                        @csrf
                        <button type="submit" class="min-h-9 w-full rounded border border-white/30 text-xs font-semibold hover:bg-white/10">Sign out</button>
                    </form>
                </div>
            </div>
        </aside>
    @else
        <header class="bg-emerald-900 text-white print:hidden">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-3 sm:px-6 lg:px-8">
                <a href="{{ route('home') }}" class="text-xl font-extrabold tracking-tight">JhutLedger<span class="text-thread">BD</span></a>
                <nav aria-label="Main" class="order-last flex w-full gap-1 overflow-x-auto sm:order-none sm:w-auto sm:flex-1">
                    @foreach (array_filter($menu['Marketplace'], $canSee) as $link)
                        <a href="{{ route($link[0]) }}" class="side-link whitespace-nowrap" @if($isCurrent($link[0])) aria-current="page" @endif>{{ $link[1] }}</a>
                    @endforeach
                </nav>
                <div class="flex items-center gap-2 text-sm font-semibold">
                    <a href="{{ route('login') }}" class="flex min-h-10 items-center rounded px-3 hover:bg-white/10">Log in</a>
                    <a href="{{ route('register') }}" class="flex min-h-10 items-center rounded bg-white px-4 text-emerald-900 hover:bg-emerald-50">Register</a>
                </div>
            </div>
        </header>
    @endauth

    <div @class(['app-main', 'lg:ml-60' => auth()->check()])>
        <main id="content" class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            @if (session('success'))
                <div role="status" class="mb-5 rounded-lg border border-emerald-700/30 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
                    {{ session('success') }}
                </div>
            @endif

            @if ($errors->any())
                <div role="alert" class="mb-5 rounded-lg border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-900">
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
    </div>
</body>
</html>
