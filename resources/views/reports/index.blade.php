@extends('layouts.app')
@section('title', 'Laporan Inventaris')

@section('content')
@php
    $qs = fn (array $extra = []) => array_merge(request()->query(), $extra);
    $maxClosing = max(1, (int) $byCategory->max('closing'));
@endphp
<x-page-head eyebrow="Audit & Pelaporan Inventaris" title="Laporan Inventaris" desc="Kompilasi dan analisis persediaan produk, mutasi logistik, serta pengawasan kedaluwarsa batch berbasis catatan ledger.">
    <button type="button" onclick="window.print()" class="btn-ghost no-print"><x-icon name="printer" class="size-4" /> Cetak / PDF</button>
    <a href="{{ route('reports.export', $qs()) }}" class="btn-primary no-print"><x-icon name="download" class="size-4" /> Ekspor CSV (Excel)</a>
</x-page-head>

<section class="card p-5 no-print">
    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['stok' => ['Laporan Stok', 'clipboard-check'], 'pergerakan' => ['Laporan Pergerakan Stok', 'arrow-left-right'], 'kedaluwarsa' => ['Laporan Kedaluwarsa Batch', 'calendar']] as $k => [$l, $ic])
            <a href="{{ route('reports.index', $qs(['tab' => $k, 'page' => null])) }}" class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold {{ $tab === $k ? 'bg-navy text-white shadow' : 'bg-tint text-slate hover:bg-tint-2' }}"><x-icon :name="$ic" class="size-4" /> {{ $l }}</a>
        @endforeach
    </div>
    <form method="GET" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_auto]">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div><label class="label">Dari Tanggal</label><input type="date" name="from" value="{{ $from->format('Y-m-d') }}" class="input"></div>
        <div><label class="label">Sampai Tanggal</label><input type="date" name="to" value="{{ $to->format('Y-m-d') }}" class="input"></div>
        <div><label class="label">Kategori Skincare</label><select name="category" class="select"><option value="">Semua Kategori</option>@foreach ($categories as $c)<option @selected($category === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="flex items-end"><button class="btn-primary w-full"><x-icon name="sliders-horizontal" class="size-4" /> Terapkan</button></div>
    </form>
    <p class="mt-3 text-xs text-slate">Periode: <b>{{ $from->translatedFormat('d M Y') }}</b> – <b>{{ $to->translatedFormat('d M Y') }}</b></p>
</section>

<div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-stat label="Valuasi Fisik & Volume" :value="number_format($totals['closing'])" icon="package" :sub="$totals['skus'].' SKU bergerak / bersaldo'" />
    <x-stat label="Inbound (Periode)" :value="'+'.number_format($totals['in'])" icon="arrow-down-left" tone="green" sub="Stok awal, masuk, & penyesuaian (+)" />
    <x-stat label="Outbound (Periode)" :value="'−'.number_format($totals['out'])" icon="arrow-up-right" sub="Stok keluar & penyesuaian (−)" />
    <x-stat label="Peringatan Kedaluwarsa" :value="$bands['segera'].' Batch'" icon="triangle-alert" tone="amber" :sub="$bands['expired'].' batch sudah kedaluwarsa'" />
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
    <section class="card p-6 xl:col-span-2">
        <div class="flex items-center justify-between"><h2 class="font-display text-lg font-extrabold text-navy">Ringkasan Pergerakan & Saldo per Kategori</h2>
            <span class="rounded-md bg-tint-2 px-2 py-1 text-[10px] font-bold uppercase text-navy-2">{{ $to->translatedFormat('M Y') }}</span></div>
        <div class="mt-5 space-y-5">
            @forelse ($byCategory as $name => $c)
                <div><div class="mb-1.5 flex justify-between text-sm"><span class="font-semibold">{{ $name }}</span><span class="font-semibold text-navy">{{ number_format($c['closing']) }} Unit Tersisa</span></div>
                    <div class="h-2.5 overflow-hidden rounded-full bg-tint-2"><div class="h-full rounded-full bg-navy" style="width: {{ round($c['closing'] / $maxClosing * 100) }}%"></div></div>
                    <div class="mt-1 flex justify-between text-[11px] font-semibold"><span class="text-ok">+{{ number_format($c['in']) }} Masuk</span><span class="text-navy-2">−{{ number_format($c['out']) }} Keluar</span></div></div>
            @empty<p class="py-6 text-center text-sm text-slate">Tidak ada data pada periode ini.</p>@endforelse
        </div>
    </section>
    <section class="card p-6">
        <h2 class="font-display text-lg font-extrabold text-navy">Pengawasan Kedaluwarsa</h2>
        <p class="mt-1 text-sm text-slate">Batch bersaldo berdasarkan sisa masa simpan (prinsip FEFO).</p>
        @php $tot = max(1, array_sum($bands)); @endphp
        <div class="mt-5 space-y-2.5 text-sm">
            @foreach ([['aman', 'Status Aman (> 12 bulan)', 'bg-ok-bg text-ok'], ['perhatian', 'Perhatian (3–12 bulan)', 'bg-tint-2 text-navy-2'], ['segera', 'Segera Kedaluwarsa (< 90 hari)', 'bg-warn-bg text-warn'], ['expired', 'Kedaluwarsa', 'bg-bad-bg text-bad']] as [$k, $l, $c])
                <div class="flex items-center justify-between rounded-xl px-4 py-3 font-semibold {{ $c }}"><span>{{ $l }}</span><span>{{ $bands[$k] }} <span class="text-xs font-medium opacity-70">({{ round($bands[$k] / $tot * 100, 1) }}%)</span></span></div>
            @endforeach
        </div>
    </section>
</div>

<section class="card mt-6 overflow-hidden">
    <div class="p-6 pb-3"><h2 class="font-display text-xl font-extrabold text-navy">
        {{ ['stok' => 'Rincian Lembar Kerja Laporan Inventaris', 'pergerakan' => 'Rincian Pergerakan Stok', 'kedaluwarsa' => 'Rincian Kedaluwarsa Batch'][$tab] }}</h2></div>
    <div class="overflow-x-auto">
    @if ($tab === 'stok')
        <table class="w-full min-w-[880px]"><thead class="bg-tint"><tr><th class="th">Kode / SKU</th><th class="th">Nama Produk</th><th class="th">Kategori</th><th class="th text-right">Stok Awal</th><th class="th text-right">Total Masuk (+)</th><th class="th text-right">Total Keluar (−)</th><th class="th text-right">Saldo Akhir</th><th class="th">Batch Terdekat Exp</th></tr></thead>
            <tbody class="divide-y divide-line/60">
            @forelse ($rows as $r)
                <tr class="hover:bg-canvas"><td class="td font-mono text-xs font-bold text-navy">{{ $r->product->sku }}</td><td class="td font-semibold">{{ $r->product->name }}</td><td class="td"><x-badge tone="blue">{{ $r->product->category }}</x-badge></td>
                    <td class="td text-right font-mono">{{ number_format($r->opening) }}</td><td class="td text-right font-mono font-semibold text-ok">+{{ number_format($r->in) }}</td><td class="td text-right font-mono font-semibold text-bad">−{{ number_format($r->out) }}</td>
                    <td class="td text-right font-mono font-bold text-navy">{{ number_format($r->closing) }}</td>
                    <td class="td text-xs">@if ($r->nearest)@php $s = $r->nearest->expiryState(); @endphp<x-badge :tone="['safe' => 'green', 'soon' => 'amber', 'expired' => 'red'][$s]">{{ $r->nearest->batch_code }} · {{ $r->nearest->expiry_date->format('d/m/Y') }}</x-badge>@else—@endif</td></tr>
            @empty<tr><td colspan="8" class="td py-12 text-center text-slate">Tidak ada data pada periode ini.</td></tr>@endforelse</tbody></table>
    @elseif ($tab === 'pergerakan')
        <table class="w-full min-w-[820px]"><thead class="bg-tint"><tr><th class="th">ID</th><th class="th">Jenis</th><th class="th">Produk</th><th class="th">Batch</th><th class="th text-right">Jumlah</th><th class="th text-right">Saldo</th><th class="th">Waktu</th><th class="th">Status</th></tr></thead>
            <tbody class="divide-y divide-line/60">
            @forelse ($movements as $t)
                <tr class="hover:bg-canvas"><td class="td font-mono text-xs font-bold text-navy">{{ $t->transaction_code }}</td><td class="td"><x-tx-type :tx="$t" /></td><td class="td font-semibold">{{ $t->batch->product->name }}</td><td class="td font-mono text-xs">{{ $t->batch->batch_code }}</td>
                    <td class="td text-right"><x-qty :tx="$t" /></td><td class="td text-right font-mono text-slate">{{ number_format($t->balance_after) }}</td><td class="td text-sm">{{ $t->occurred_at->format('d/m/Y H:i') }}</td><td class="td"><x-onchain :status="$t->onchain_status" /></td></tr>
            @empty<tr><td colspan="8" class="td py-12 text-center text-slate">Tidak ada pergerakan pada periode ini.</td></tr>@endforelse</tbody></table>
        @if ($movements->hasPages())<div class="border-t border-line/60 p-4">{{ $movements->links() }}</div>@endif
    @else
        <table class="w-full min-w-[720px]"><thead class="bg-tint"><tr><th class="th">Batch</th><th class="th">Produk</th><th class="th text-right">Stok</th><th class="th">Kedaluwarsa</th><th class="th">Sisa Waktu</th><th class="th">Status</th></tr></thead>
            <tbody class="divide-y divide-line/60">
            @forelse ($expiring as $b)
                @php $s = $b->expiryState(); $d = $b->daysLeft(); @endphp
                <tr class="hover:bg-canvas"><td class="td font-mono text-xs font-bold text-navy">{{ $b->batch_code }}</td><td class="td font-semibold">{{ $b->product->name }}</td><td class="td text-right font-mono font-bold">{{ number_format($b->quantity) }}</td>
                    <td class="td">{{ $b->expiry_date->translatedFormat('d M Y') }}</td><td class="td text-sm font-medium {{ $s === 'safe' ? 'text-ok' : ($s === 'soon' ? 'text-warn' : 'text-bad') }}">{{ $s === 'expired' ? 'Lewat '.abs($d).' hari' : $d.' hari' }}</td>
                    <td class="td"><x-badge :tone="['safe' => 'green', 'soon' => 'amber', 'expired' => 'red'][$s]" dot>{{ ['safe' => 'Aman', 'soon' => 'Segera', 'expired' => 'Kedaluwarsa'][$s] }}</x-badge></td></tr>
            @empty<tr><td colspan="6" class="td py-12 text-center text-slate">Tidak ada batch bersaldo.</td></tr>@endforelse</tbody></table>
        @if ($expiring->hasPages())<div class="border-t border-line/60 p-4">{{ $expiring->links() }}</div>@endif
    @endif
    </div>
</section>

<section class="mt-6 flex items-start gap-4 rounded-2xl bg-tint p-6">
    <span class="grid size-12 shrink-0 place-items-center rounded-full bg-warn-bg text-warn"><x-icon name="badge-check" class="size-6" /></span>
    <div><p class="text-[11px] font-bold uppercase tracking-wider text-navy-2">Keabsahan Laporan</p>
        <p class="mt-1 text-sm leading-relaxed text-slate">Laporan ini dihasilkan {{ now()->translatedFormat('d M Y, H:i') }} WIB oleh <b class="text-ink">{{ $signer->name }}</b>
            ({{ $signer->roleLabel() }}@if ($signer->wallet_address), wallet <span class="font-mono">{{ $signer->shortWallet() }}</span>@endif) dari saldo ledger. Angka dihitung dari catatan transaksi, bukan input manual.</p></div>
</section>
@endsection
