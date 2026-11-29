@extends('layouts.app')
@section('title', 'Pelacakan Batch')

@section('content')
@php $state = $batch?->expiryState(); @endphp
<x-page-head eyebrow="Audit Siklus Hidup Ledger" title="Pelacakan Batch" desc="Lacak siklus hidup, asal-usul, dan rantai pergerakan stok produk skincare berbasis log immutable.">
    @if ($batch)<button type="button" onclick="window.print()" class="btn-ghost"><x-icon name="printer" class="size-4" /> Cetak Riwayat</button>@endif
    <a href="{{ route('stock-transactions.index', ['search' => $batch?->batch_code]) }}" class="btn-primary"><x-icon name="external-link" class="size-4" /> Lihat di Ledger</a>
</x-page-head>

<form method="GET" class="card p-6">
    <label class="label" for="code">Pencarian Kode Batch Skincare Terverifikasi</label>
    <div class="flex flex-col gap-3 sm:flex-row">
        <div class="relative flex-1"><x-icon name="qr-code" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-mute" />
            <input id="code" name="code" value="{{ $code }}" class="input !pl-10 font-mono" placeholder="BTH-SRM-2401" required></div>
        <button class="btn-primary"><x-icon name="search" class="size-4" /> Lacak Batch</button>
    </div>
    @if ($recent->isNotEmpty())
        <div class="mt-4 flex flex-wrap items-center gap-2 text-xs text-slate"><span>Pilihan cepat:</span>
            @foreach ($recent as $r)<a href="{{ route('tracking.index', ['code' => $r->batch_code]) }}" class="rounded-full bg-tint-2 px-3 py-1.5 font-mono font-semibold text-navy-2 hover:bg-tint-3">{{ $r->batch_code }} <span class="font-sans font-normal text-slate">({{ \Illuminate\Support\Str::limit($r->product->name, 22) }})</span></a>@endforeach</div>
    @endif
</form>

@if ($code !== '' && ! $batch)
    <div class="card mt-6 p-10 text-center"><x-icon name="search" class="mx-auto size-8 text-mute" /><p class="mt-3 font-semibold text-ink">Batch “{{ $code }}” tidak ditemukan.</p><p class="text-sm text-slate">Periksa kembali kode batch atau pilih dari daftar cepat.</p></div>
@elseif ($batch)
    <section class="card mt-6 p-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div class="flex items-start gap-4">
                <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-tint-2 text-navy-2"><x-icon name="flask-conical" class="size-7" /></span>
                <div>
                    <div class="flex flex-wrap items-center gap-2"><span class="rounded bg-tint-2 px-2 py-1 font-mono text-xs font-bold text-navy-2">{{ $batch->batch_code }}</span>
                        @if ($batch->status === 'karantina')<x-badge tone="red" dot>Karantina</x-badge>
                        @else<x-badge :tone="['safe' => 'green', 'soon' => 'amber', 'expired' => 'red'][$state]" dot>{{ ['safe' => 'Aman / Aktif', 'soon' => 'Segera Kedaluwarsa', 'expired' => 'Kedaluwarsa'][$state] }}</x-badge>@endif
                        <span class="text-xs text-slate">Kategori: {{ $batch->product->category }}</span></div>
                    <h2 class="mt-1 font-display text-2xl font-extrabold text-navy">{{ $batch->product->name }}</h2>
                </div>
            </div>
            <div class="flex gap-8 text-sm"><div><p class="text-xs text-slate">Nomor Izin Edar BPOM</p><p class="font-mono font-bold text-navy">{{ $batch->product->bpom_number ?? '—' }}</p></div>
                <div><p class="text-xs text-slate">SKU Produk</p><p class="font-mono font-bold text-navy">{{ $batch->product->sku }}</p></div></div>
        </div>
        <div class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl bg-tint p-4"><p class="text-xs text-slate">Stok Awal Batch</p><p class="font-display text-2xl font-extrabold text-navy">{{ number_format($batch->initial_stock) }} <span class="text-sm font-medium">unit</span></p><p class="text-[11px] text-slate">Dicatat saat registrasi batch</p></div>
            <div class="rounded-xl bg-tint p-4"><p class="text-xs text-slate">Stok Tersedia Saat Ini</p><p class="font-display text-2xl font-extrabold text-navy-2">{{ number_format($batch->quantity) }} <span class="text-sm font-medium text-slate">/ {{ $batch->initial_stock ? round($batch->quantity / $batch->initial_stock * 100) : 0 }}%</span></p><p class="text-[11px] text-slate">Saldo ledger terakhir</p></div>
            <div class="rounded-xl bg-tint p-4"><p class="text-xs text-slate">Masa Kedaluwarsa (Exp)</p><p class="font-display text-2xl font-extrabold text-navy">{{ $batch->expiry_date->translatedFormat('d M Y') }}</p>
                <p class="text-[11px] font-semibold {{ $state === 'safe' ? 'text-ok' : ($state === 'soon' ? 'text-warn' : 'text-bad') }}">{{ $state === 'expired' ? 'Lewat '.abs($batch->daysLeft()).' hari' : $batch->daysLeft().' hari tersisa' }}</p></div>
            <div class="rounded-xl bg-tint p-4"><p class="text-xs text-slate">Pendaftaran On-Chain</p><div class="mt-1"><x-hash :value="$batch->onchain_tx_hash" /></div>
                <p class="mt-1 text-[11px] text-slate">{{ $batch->onchain_block ? 'Blok #'.number_format($batch->onchain_block) : ($batch->onchain_status === 'simulated' ? 'Mode simulasi' : 'Belum terdaftar') }}</p></div>
        </div>
    </section>

    <div class="mt-8 flex items-end justify-between"><div><h2 class="font-display text-xl font-extrabold text-navy">Rantai Logistik &amp; Rekam Jejak Stok</h2>
        <p class="text-sm text-slate">Kronologi pergerakan unit fisik yang dicatat di ledger.</p></div>
        <span class="rounded-lg bg-tint-2 px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider text-navy-2">Total event: {{ $events->count() }} transaksi</span></div>

    <ol class="relative mt-5 space-y-4 before:absolute before:bottom-4 before:left-[19px] before:top-4 before:w-px before:bg-line">
        @foreach ($events as $i => $e)
            @php $icons = ['awal' => 'circle-check', 'masuk' => 'arrow-down-left', 'keluar' => 'arrow-up-right', 'penyesuaian_naik' => 'clipboard-check', 'penyesuaian_turun' => 'clipboard-check']; @endphp
            <li class="relative flex gap-4">
                <span class="relative z-10 grid size-10 shrink-0 place-items-center rounded-full {{ $e->type === 'awal' ? 'bg-navy text-white' : 'bg-tint-3 text-navy-2' }}"><x-icon :name="$icons[$e->type]" class="size-[18px]" /></span>
                <div class="card flex-1 p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2"><h3 class="font-display font-extrabold text-navy">{{ $e->label() }}@if ($e->notes && $e->type !== 'awal') <span class="font-medium text-slate">— {{ $e->notes }}</span>@endif</h3>
                            <x-onchain :status="$e->onchain_status" />
                            @if ($i === 0 && $events->count() > 1)<x-badge tone="gray">Terbaru</x-badge>@endif
                            @if ($e->type === 'awal')<x-badge tone="gray">Genesis Event</x-badge>@endif</div>
                        <span class="text-xs text-slate">{{ $e->occurred_at->translatedFormat('d M Y, H:i') }} WIB</span>
                    </div>
                    <div class="mt-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div><p class="text-xs text-slate">Mutasi Volume</p><p class="mt-0.5 font-display text-lg font-extrabold {{ $e->isIncoming() ? 'text-ok' : 'text-bad' }}">{{ $e->isIncoming() ? '+' : '−' }}{{ number_format($e->quantity) }} Unit</p></div>
                        <div><p class="text-xs text-slate">Saldo Akhir Batch</p><p class="mt-0.5 font-display text-lg font-extrabold text-navy">{{ number_format($e->balance_after) }} Unit</p></div>
                        <div><p class="text-xs text-slate">Penanggung Jawab</p><p class="mt-0.5 font-semibold">{{ $e->user?->name ?? '—' }}</p><p class="text-xs text-slate">{{ $e->user?->roleLabel() }}</p></div>
                        <div><p class="text-xs text-slate">Audit On-Chain</p><div class="mt-1"><x-hash :value="$e->blockchain_tx_hash" /></div><p class="mt-1 font-mono text-[10px] text-slate">{{ $e->block_number ? 'Blok #'.number_format($e->block_number) : $e->transaction_code }}</p></div>
                    </div>
                </div>
            </li>
        @endforeach
    </ol>
@else
    <div class="card mt-6 p-10 text-center text-sm text-slate"><x-icon name="radar" class="mx-auto size-8 text-mute" /><p class="mt-3">Masukkan kode batch untuk melihat rekam jejaknya.</p></div>
@endif
@endsection
