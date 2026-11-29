@php
    $user = auth()->user();
    $live = config('skinventory.mode') === 'live';
    $net = config('skinventory.network');
    $pendingCount = $user->isAuditor() ? \App\Models\StockReport::where('status', 'pending')->whereIn('type', \App\Models\StockReport::ADJUSTMENTS)->count() : 0;

    $menu = [
        ['dashboard', 'Dashboard', 'layout-dashboard', 'dashboard', null],
        ['products.*', 'Data Produk', 'package', 'products.index', null],
        ['batches.*', 'Data Batch', 'flask-conical', 'batches.index', null],
        ['stock-reports.*', 'Transaksi Stok', 'arrow-left-right', 'stock-reports.index', ['petugas', 'auditor']],
        ['stock-transactions.*', 'Riwayat Transaksi', 'receipt-text', 'stock-transactions.index', null],
        ['tracking.*', 'Pelacakan Batch', 'radar', 'tracking.index', null],
        ['verification.*', 'Verifikasi Blockchain', 'shield-check', 'verification.index', ['auditor']],
        ['reports.*', 'Laporan', 'chart-column', 'reports.index', ['admin', 'auditor']],
        ['users.*', 'Manajemen Pengguna', 'user-cog', 'users.index', ['admin']],
    ];

    $clientConfig = [
        'mode' => config('skinventory.mode'),
        'network' => [
            'name' => $net['name'], 'chainId' => $net['chain_id'], 'rpcUrl' => $net['public_rpc_url'],
            'explorer' => $net['explorer_url'], 'currency' => $net['currency'],
        ],
        'contract' => config('skinventory.contract_address'),
        'wallet' => $user->wallet_address,
        'urls' => ['confirm' => route('chain.confirm')],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SKINVENTORY') · SKINVENTORY</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
<script id="skin-config" type="application/json">{!! json_encode($clientConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!}</script>

<div class="flex min-h-screen">
    {{-- ============ SIDEBAR ============ --}}
    <div id="sidebar-overlay" class="fixed inset-0 z-30 hidden bg-navy/50 lg:hidden" data-sidebar-close></div>
    <aside id="sidebar" class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-navy text-white transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0">
        <div class="px-6 pb-4 pt-7">
            <div class="font-display text-xl font-extrabold tracking-tight">SKINVENTORY</div>
            <div class="mt-0.5 font-mono text-[10px] font-semibold uppercase tracking-[0.18em] text-gold">Derm-Ledger</div>
        </div>

        <p class="px-6 pb-2 pt-4 text-[10px] font-bold uppercase tracking-[0.16em] text-white/40">Menu Operasional</p>
        <nav class="flex-1 space-y-1 overflow-y-auto px-3 pb-4">
            @foreach ($menu as [$pattern, $label, $icon, $route, $roles])
                @continue($roles && ! in_array($user->role, $roles, true))
                <a href="{{ route($route) }}" class="nav-link {{ request()->routeIs($pattern) ? 'active' : '' }}">
                    <x-icon :name="$icon" class="size-[18px] shrink-0" />
                    <span class="flex-1">{{ $label }}</span>
                    @if ($route === 'stock-reports.index' && $pendingCount > 0)
                        <span class="rounded-full bg-gold px-1.5 py-0.5 text-[10px] font-bold text-navy">{{ $pendingCount }}</span>
                    @endif
                    @if ($roles && count($roles) === 1)
                        <span class="rounded bg-gold/20 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wider text-gold">{{ $roles[0] === 'admin' ? 'Admin' : 'Auditor' }}</span>
                    @endif
                </a>
            @endforeach
        </nav>

        <div class="space-y-2 p-4">
            <div class="flex items-center justify-between rounded-lg bg-white/5 px-3 py-2 font-mono text-[11px] text-white/80">
                <span class="flex items-center gap-2">
                    <span class="size-1.5 rounded-full {{ $live ? 'bg-emerald-400' : 'bg-gold' }}"></span>
                    {{ $live ? $net['name'] : 'Mode Simulasi' }}
                </span>
                <span class="text-white/40">{{ $live ? 'live' : 'demo' }}</span>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="nav-link w-full"><x-icon name="log-out" class="size-[18px]" /> Keluar / Disconnect</button>
            </form>
        </div>
    </aside>

    {{-- ============ KONTEN ============ --}}
    <div class="flex min-w-0 flex-1 flex-col">
        <header data-app-header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-line/70 bg-white/90 px-4 backdrop-blur sm:px-8">
            <button type="button" class="grid size-9 place-items-center rounded-lg text-slate hover:bg-tint lg:hidden" data-sidebar-open aria-label="Menu"><x-icon name="menu" /></button>
            <div class="flex items-center gap-2 text-sm font-medium text-slate"><x-icon name="warehouse" class="size-4" /> Beranda</div>

            <div class="ml-auto flex items-center gap-2 sm:gap-3">
                @if ($live)
                    <span id="net-pill" data-state="idle" class="hidden items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-semibold sm:inline-flex">
                        <span class="size-2 rounded-full bg-current"></span><span data-net-label>{{ $net['name'] }}</span>
                    </span>
                    <button type="button" id="wallet-pill" data-wallet-connect class="inline-flex items-center gap-2 rounded-full border border-line bg-tint px-3 py-1.5 font-mono text-xs font-medium text-navy-2 hover:bg-tint-2">
                        <x-icon name="wallet" class="size-3.5" />
                        <span data-wallet-label>{{ $user->shortWallet() ?? 'Hubungkan wallet' }}</span>
                    </button>
                @else
                    <span class="hidden items-center gap-2 rounded-full border border-warn/20 bg-warn-bg px-3 py-1.5 text-xs font-semibold text-warn sm:inline-flex"><span class="size-2 rounded-full bg-current"></span> Mode Simulasi</span>
                @endif

                <div class="ml-1 flex items-center gap-3 border-l border-line pl-3 sm:pl-4">
                    <div class="hidden text-right sm:block">
                        <div class="text-sm font-semibold leading-tight text-ink">{{ $user->name }}</div>
                        <span class="mt-0.5 inline-block rounded bg-tint-2 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wider text-navy-2">{{ $user->roleLabel() }}</span>
                    </div>
                    <span class="grid size-9 place-items-center rounded-full bg-navy-2 text-xs font-bold text-white">{{ $user->initials() }}</span>
                </div>
            </div>
        </header>

        <main class="flex-1 px-4 py-6 sm:px-8 sm:py-8">
            <x-flash />
            @if (session('autochain'))
                <div id="autochain" hidden data-chain='@json(['steps' => session('autochain')])'></div>
            @endif
            @yield('content')
        </main>
    </div>
</div>

{{-- Panel status transaksi MetaMask --}}
<div id="chain-toast" class="no-print fixed bottom-5 right-5 z-50 hidden w-[22rem] max-w-[calc(100vw-2rem)] rounded-2xl border border-line bg-white p-4 shadow-xl" role="status" aria-live="polite">
    <div class="flex items-start gap-3">
        <span id="chain-toast-icon" class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full bg-tint-2 text-navy-2"></span>
        <div class="min-w-0 flex-1">
            <p id="chain-toast-title" class="text-sm font-bold text-navy"></p>
            <p id="chain-toast-body" class="mt-0.5 break-words text-xs leading-relaxed text-slate"></p>
            <button id="chain-toast-retry" type="button" class="btn-primary btn-sm mt-3 hidden">Coba lagi</button>
        </div>
        <button type="button" id="chain-toast-close" class="text-mute hover:text-ink" aria-label="Tutup"><x-icon name="x" class="size-4" /></button>
    </div>
</div>
</body>
</html>
