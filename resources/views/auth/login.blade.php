@php
    $live = config('skinventory.mode') === 'live';
    $net = config('skinventory.network');
    $contract = config('skinventory.contract_address');
    $cfg = [
        'mode' => config('skinventory.mode'),
        'network' => ['name' => $net['name'], 'chainId' => $net['chain_id'], 'rpcUrl' => $net['public_rpc_url'], 'explorer' => $net['explorer_url'], 'currency' => $net['currency']],
        'contract' => $contract, 'wallet' => null, 'urls' => ['confirm' => ''],
        'auth' => ['nonce' => route('wallet.nonce'), 'verify' => route('wallet.verify')],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk · SKINVENTORY</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="grid min-h-screen place-items-center bg-canvas px-4 py-10 font-sans text-ink antialiased">
<script id="skin-config" type="application/json">{!! json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!}</script>

<div class="card w-full max-w-lg p-8 sm:p-10">
    <div class="relative mx-auto mb-5 grid size-20 place-items-center rounded-2xl bg-tint">
        <x-icon name="boxes" class="size-9 text-navy-2" />
        <span class="absolute -right-1.5 -top-1.5 size-4 rounded-full bg-navy"></span>
    </div>
    <h1 class="text-center font-display text-4xl font-extrabold tracking-tight text-navy">SKINVENTORY</h1>
    <p class="mt-1 text-center text-sm text-slate">Sistem inventaris skincare berbasis blockchain</p>

    <div id="wallet-status" class="mt-6 flex items-center justify-between rounded-xl bg-tint px-4 py-2.5 text-xs font-semibold text-ink">
        <span class="flex items-center gap-2"><i class="size-2 rounded-full {{ $live ? 'bg-gold' : 'bg-gold' }}"></i><span>{{ $live ? 'Status: Menunggu Koneksi Wallet' : 'Status: Mode Simulasi (tanpa wallet)' }}</span></span>
        <span class="rounded-full bg-white px-3 py-1 font-mono text-[11px] font-medium text-navy-2">{{ $net['name'] }}</span>
    </div>

    <button id="wallet-login" type="button" @disabled(! $live)
        class="btn-primary mt-3 w-full !rounded-xl !py-4 text-base">
        <span class="grid size-8 place-items-center rounded-full bg-white text-navy-2"><x-icon name="wallet" class="size-4" /></span>
        Hubungkan MetaMask <x-icon name="arrow-right" class="size-4" />
    </button>

    <div class="mt-3 flex gap-2.5 rounded-xl bg-tint px-4 py-3 text-[13px] leading-relaxed text-slate">
        <x-icon name="info" class="mt-0.5 size-4 shrink-0 text-navy-2" />
        <p>
            @if ($live)
                <b class="text-ink">Catatan:</b> Pastikan ekstensi MetaMask aktif di browser dan terhubung ke jaringan <b>{{ $net['name'] }}</b>. Wallet harus sudah didaftarkan oleh Admin.
            @else
                <b class="text-ink">Mode simulasi:</b> transaksi dicatat di database tanpa smart contract. Masuk memakai email di bawah. Login MetaMask aktif setelah <code class="font-mono text-xs">BLOCKCHAIN_MODE=live</code>.
            @endif
        </p>
    </div>

    <ol class="mt-6 flex items-start justify-between text-center text-xs font-medium text-ink">
        @foreach ([1 => 'Koneksi Wallet', 2 => 'Tanda Tangan EIP-4361', 3 => 'Verifikasi Role'] as $n => $label)
            <li data-step="{{ $n }}" class="flex flex-1 flex-col items-center gap-2">
                <span class="grid size-6 place-items-center rounded-full text-xs font-bold {{ $n === 1 ? 'bg-navy-2 text-white' : 'bg-tint-2 text-slate' }}">{{ $n }}</span>
                {{ $label }}
            </li>
        @endforeach
    </ol>

    <div class="my-6 flex items-center gap-3 text-[11px] font-bold uppercase tracking-wider text-mute">
        <span class="h-px flex-1 bg-line"></span> atau masuk dengan email <span class="h-px flex-1 bg-line"></span>
    </div>

    <form method="POST" action="{{ route('login.process') }}" class="space-y-4">
        @csrf
        <div>
            <label class="label" for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required class="input" placeholder="nama@skinventory.id">
        </div>
        <div>
            <label class="label" for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required class="input" placeholder="••••••••">
            @error('email')<p class="mt-2 text-xs font-medium text-bad">{{ $message }}</p>@enderror
        </div>
        <button class="btn-soft w-full">Masuk</button>
    </form>

    @if (app()->environment('local'))
        <details class="mt-5 rounded-xl border border-dashed border-line px-4 py-3 text-xs text-slate">
            <summary class="cursor-pointer font-semibold text-navy-2">Akun demo (hanya tampil di lingkungan lokal)</summary>
            <ul class="mt-2 space-y-1 font-mono text-[11px]">
                <li>auditor@skinventory.id · password</li>
                <li>admin@skinventory.id · password</li>
                <li>petugas@skinventory.id · password</li>
            </ul>
        </details>
    @endif

    <div class="mt-6 rounded-xl bg-tint px-4 py-3 text-center font-mono text-[11px] text-slate">
        Smart Contract: <span class="text-ink">{{ \App\Models\User::shorten($contract, 6, 4) }}</span> · Solidity ^0.8.24 · Ethers.js v6
    </div>
</div>
</body>
</html>
