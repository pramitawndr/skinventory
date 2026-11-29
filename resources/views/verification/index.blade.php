@extends('layouts.app')
@section('title', 'Verifikasi Blockchain')

@section('content')
@php
    $live = config('skinventory.mode') === 'live';
    $net = config('skinventory.network');
    $verdicts = [
        'verified' => ['green', 'badge-check', 'Ter-Verifikasi', 'Data transaksi sesuai 100% dengan event pada smart contract.'],
        'simulated' => ['amber', 'triangle-alert', 'Simulasi', 'Tercatat di database (mode simulasi). Belum ada bukti on-chain.'],
        'mismatch' => ['red', 'circle-x', 'Tidak Cocok', 'Data database berbeda dengan yang tercatat di blockchain. Perlu diaudit.'],
        'chain_only' => ['amber', 'triangle-alert', 'Hanya Ada di Blockchain', 'Transaksi valid di blockchain tetapi belum ada di database. Jalankan sinkronisasi.'],
        'unreachable' => ['amber', 'triangle-alert', 'Tidak Dapat Diverifikasi', 'Node blockchain tidak dapat dihubungi atau receipt tidak ditemukan.'],
        'notfound' => ['gray', 'search', 'Tidak Ditemukan', 'Tidak ada transaksi dengan hash/ID tersebut.'],
    ];
    $tx = $result ? $result['db']->first() : null;
    $ev = $result ? ($result['events'][0] ?? null) : null;
    $receipt = $result ? $result['receipt'] : null;
@endphp

<x-page-head eyebrow="Consensus Engine · EVM Audit Trail" title="Verifikasi Blockchain" desc="Validasi keaslian dan integritas transaksi inventaris dengan membandingkan database terhadap receipt dan event smart contract.">
    <span class="card flex items-center gap-2 px-4 py-2.5 text-xs font-semibold text-slate"><i class="size-2 rounded-full {{ $chain['online'] ? 'bg-emerald-500' : 'bg-gold' }}"></i>
        {{ $chain['online'] ? 'RPC terkoneksi · Blok #'.number_format($chain['block']) : ($live ? 'RPC tidak terhubung' : 'Mode simulasi') }}</span>
</x-page-head>

<section class="card grid gap-5 p-6 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ([
        ['globe', 'Blockchain Network', $net['name'], 'Chain ID '.$net['chain_id']],
        ['database', 'Smart Contract', 'SkincareInventory.sol', \App\Models\User::shorten(config('skinventory.contract_address'), 8, 6)],
        ['plug-zap', 'Mode Pencatatan', $live ? 'Live (on-chain)' : 'Simulasi', $live ? 'Ditandatangani MetaMask' : 'Tanpa smart contract'],
        ['activity', 'Status Node', $chain['online'] ? 'Aktif & Sinkron' : ($live ? 'Offline' : 'Tidak dipakai'), $chain['online'] ? 'Chain ID '.$chain['chain_id'] : '—'],
    ] as [$ic, $l, $v, $s])
        <div class="flex items-start gap-3"><span class="grid size-10 shrink-0 place-items-center rounded-xl bg-tint-2 text-navy-2"><x-icon :name="$ic" /></span>
            <div class="min-w-0"><p class="text-[10px] font-bold uppercase tracking-wider text-slate">{{ $l }}</p><p class="font-display font-extrabold text-navy">{{ $v }}</p><p class="truncate font-mono text-[11px] text-slate">{{ $s }}</p></div></div>
    @endforeach
</section>

<form method="GET" class="card mt-6 p-6">
    <div class="mb-2 flex items-center justify-between"><label class="label !mb-0" for="q">Masukkan Hash Transaksi (Tx Hash) atau ID Transaksi</label>
        <span class="flex gap-3 text-xs font-semibold text-navy-2">@if ($sample)<a href="{{ route('verification.index', ['q' => $sample]) }}" class="hover:underline">Gunakan sampel valid</a>@endif
            @if ($q !== '')<a href="{{ route('verification.index') }}" class="text-slate hover:underline">Bersihkan</a>@endif</span></div>
    <div class="flex flex-col gap-3 sm:flex-row">
        <div class="relative flex-1"><x-icon name="hash" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-mute" />
            <input id="q" name="q" value="{{ $q }}" class="input !pl-10 font-mono text-[13px]" placeholder="0x… atau TXN-2026-0001" required></div>
        <button class="btn-primary"><x-icon name="shield-check" class="size-4" /> Verifikasi Transaksi</button>
    </div>
    <p class="mt-2 text-xs text-slate">{{ $live ? 'Setiap pencarian membaca receipt langsung dari node blockchain.' : 'Mode simulasi: pencarian hanya memeriksa database. Aktifkan mode live untuk verifikasi on-chain.' }}</p>
</form>

@if ($result)
    @php [$tone, $icon, $title, $desc] = $verdicts[$result['verdict']]; $c = ['green' => 'bg-ok-bg text-ok border-ok/20', 'amber' => 'bg-warn-bg text-warn border-warn/20', 'red' => 'bg-bad-bg text-bad border-bad/20', 'gray' => 'bg-tint text-slate border-line'][$tone]; @endphp
    <section class="mt-6 flex flex-col gap-4 rounded-2xl border p-6 sm:flex-row sm:items-center {{ $c }}">
        <span class="grid size-14 shrink-0 place-items-center rounded-full bg-white/70"><x-icon :name="$icon" class="size-7" /></span>
        <div class="flex-1"><x-badge :tone="$tone">{{ $title }}</x-badge><p class="mt-2 font-display text-lg font-extrabold">{{ $desc }}</p>
            @if ($result['error'])<p class="mt-1 text-sm">{{ $result['error'] }}</p>@endif</div>
        @if ($tx)<div class="rounded-xl bg-white/70 px-4 py-3 text-right"><p class="text-[10px] font-bold uppercase tracking-wider">Waktu</p><p class="font-display font-extrabold">{{ $tx->occurred_at->translatedFormat('d M Y, H:i') }} WIB</p></div>@endif
    </section>

    @if ($tx || $ev)
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="card p-6">
                <div class="flex items-center justify-between"><h2 class="flex items-center gap-2 font-display text-lg font-extrabold text-navy"><x-icon name="package" class="text-navy-2" /> Parameter Transaksi</h2>
                    @if ($tx)<x-tx-type :tx="$tx" />@endif</div>
                <dl class="mt-5 space-y-4 text-sm">
                    @if ($tx)
                        <div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate">ID / Hash Transaksi</dt><dd class="mt-1 flex flex-wrap gap-2"><span class="font-mono font-bold text-navy">{{ $tx->transaction_code }}</span><x-hash :value="$tx->blockchain_tx_hash" :head="12" :tail="10" /></dd></div>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="rounded-xl bg-tint p-4"><dt class="text-[10px] font-bold uppercase tracking-wider text-slate">Kode Batch</dt><dd class="mt-1 font-mono font-bold text-navy">{{ $tx->batch->batch_code }}</dd><dd class="text-xs text-slate">Exp {{ $tx->batch->expiry_date->format('d M Y') }}</dd></div>
                            <div class="rounded-xl bg-tint p-4"><dt class="text-[10px] font-bold uppercase tracking-wider text-slate">Jumlah Mutasi</dt><dd class="mt-1"><x-qty :tx="$tx" /></dd><dd class="text-xs text-slate">Saldo: {{ number_format($tx->balance_after) }} unit</dd></div>
                        </div>
                        <div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate">Produk</dt><dd class="mt-1 font-semibold">{{ $tx->batch->product->name }}</dd><dd class="text-xs text-slate">{{ $tx->batch->product->bpom_number ? 'BPOM '.$tx->batch->product->bpom_number : '' }}</dd></div>
                        @if ($tx->notes)<div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate">Catatan / Alasan</dt><dd class="mt-1">{{ $tx->notes }}</dd></div>@endif
                    @else
                        <div class="rounded-xl bg-tint p-4"><dt class="text-[10px] font-bold uppercase tracking-wider text-slate">Event On-Chain</dt><dd class="mt-1 font-semibold">Batch #{{ $ev['batchId'] }} · {{ \App\Models\StockTransaction::LABELS[$ev['type']] ?? '?' }} {{ number_format($ev['amount']) }} unit</dd></div>
                    @endif
                </dl>
            </section>

            <section class="card p-6">
                <div class="flex items-center justify-between"><h2 class="flex items-center gap-2 font-display text-lg font-extrabold text-navy"><x-icon name="shield-check" class="text-navy-2" /> Data Kriptografis &amp; Bukti Ledger</h2></div>
                @if ($receipt)
                    <dl class="mt-5 space-y-4 text-sm">
                        <div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate">Wallet Penandatangan</dt><dd class="mt-1 break-all font-mono text-[13px] font-semibold text-navy">{{ $receipt['from'] ?? '—' }}</dd>
                            @if ($tx?->user)<dd class="text-xs text-slate">Penanggung jawab: {{ $tx->user->name }} ({{ $tx->user->roleLabel() }})</dd>@endif</div>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="rounded-xl bg-tint p-4"><dt class="text-[10px] font-bold uppercase tracking-wider text-slate">Nomor Blok</dt><dd class="mt-1 font-mono font-bold text-navy">#{{ number_format(hexdec($receipt['blockNumber'])) }}</dd></div>
                            <div class="rounded-xl bg-tint p-4"><dt class="text-[10px] font-bold uppercase tracking-wider text-slate">Status Receipt</dt><dd class="mt-1 font-mono font-bold {{ ($receipt['status'] ?? '') === '0x1' ? 'text-ok' : 'text-bad' }}">{{ ($receipt['status'] ?? '') === '0x1' ? 'Success (0x1)' : 'Reverted' }}</dd></div>
                        </div>
                        <div class="flex items-center justify-between rounded-xl bg-tint p-4"><div><dt class="text-[10px] font-bold uppercase tracking-wider text-slate">Gas Terpakai</dt><dd class="mt-1 font-mono font-bold text-navy">{{ number_format(hexdec($receipt['gasUsed'])) }}</dd></div>
                            <x-icon name="fuel" class="size-5 text-navy-2" /></div>
                        @if ($ev)<div class="flex items-center justify-between text-xs"><span class="text-slate">Event on-chain</span><span class="font-mono font-semibold text-navy">StockTransaction #{{ $ev['transactionId'] }}</span></div>@endif
                    </dl>
                @else
                    <p class="mt-5 rounded-xl bg-tint p-5 text-sm text-slate">{{ $live ? 'Receipt blockchain tidak tersedia untuk catatan ini.' : 'Mode simulasi: tidak ada receipt blockchain. Hash pada catatan ini dibuat lokal untuk demo dan tidak dapat diperiksa di block explorer.' }}</p>
                @endif
                @if (! empty($result['checks']))
                    <ul class="mt-5 space-y-2 border-t border-line/60 pt-4 text-xs">
                        @foreach ($result['checks'] as $ck)<li class="flex items-start gap-2 {{ $ck['ok'] ? 'text-ok' : 'text-bad' }}"><x-icon :name="$ck['ok'] ? 'circle-check' : 'circle-x'" class="mt-0.5 size-4 shrink-0" /> <span>{{ $ck['label'] }}</span></li>@endforeach
                    </ul>
                @endif
            </section>
        </div>

        <section class="card mt-6 flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between no-print">
            <div class="flex items-center gap-3"><x-icon name="clipboard-check" class="size-6 text-navy-2" /><div><p class="font-display font-extrabold text-navy">Audit Keamanan Ledger</p><p class="text-sm text-slate">Simpan bukti verifikasi ini sebagai arsip audit.</p></div></div>
            <div class="flex flex-wrap gap-2">
                @if ($tx && $tx->isConfirmed() && $net['explorer_url'])<a href="{{ rtrim($net['explorer_url'], '/') }}/tx/{{ $tx->blockchain_tx_hash }}" target="_blank" rel="noopener" class="btn-soft"><x-icon name="external-link" class="size-4" /> Lihat di Block Explorer</a>@endif
                <button type="button" onclick="window.print()" class="btn-primary"><x-icon name="printer" class="size-4" /> Cetak Bukti Verifikasi</button>
            </div>
        </section>
    @endif
@endif
@endsection
