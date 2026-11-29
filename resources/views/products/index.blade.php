@extends('layouts.app')
@section('title', 'Data Produk')

@section('content')
@php $isAdmin = auth()->user()->isAdmin(); $live = config('skinventory.mode') === 'live'; @endphp

<x-page-head eyebrow="Katalog Inventaris Utama" title="Data Produk" desc="Kelola master katalog produk skincare, kategori, dan pantau stok yang terakumulasi dari seluruh batch.">
    @if (auth()->user()->canViewReports())<a href="{{ route('products.export', request()->query()) }}" class="btn-ghost"><x-icon name="download" class="size-4" /> Ekspor CSV</a>@endif
    @if ($isAdmin)<a href="{{ route('products.create') }}" class="btn-primary"><x-icon name="circle-plus" class="size-4" /> Tambah Produk</a>@endif
</x-page-head>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-stat label="Total SKU Terdaftar" :value="$totalProducts.' Produk'" icon="package" :sub="$onchainCount.' tercatat di ledger'" />
    <x-stat label="Akumulasi Fisik Gudang" :value="number_format($totalUnits).' Unit'" icon="boxes" sub="Jumlah saldo seluruh batch" />
    <x-stat label="Kategori Aktif" :value="$activeCategories.' Klasifikasi'" icon="layers" sub="Berdasarkan produk aktif" />
    <x-stat label="Stok Menipis" :value="$lowStockCount.' Produk'" icon="triangle-alert" :tone="$lowStockCount ? 'amber' : 'green'" sub="Di bawah stok minimum" />
</div>

<form method="GET" class="card mt-6 flex flex-col gap-3 p-4 lg:flex-row lg:items-center">
    <div class="relative flex-1">
        <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-mute" />
        <input name="search" value="{{ request('search') }}" class="input !pl-10" placeholder="Cari berdasarkan nama, SKU, atau merek…">
    </div>
    <select name="category" class="select lg:w-52">
        <option value="">Semua Kategori</option>
        @foreach ($categories as $c)<option value="{{ $c }}" @selected(request('category') === $c)>{{ $c }}</option>@endforeach
    </select>
    <select name="active" class="select lg:w-40">
        <option value="">Semua Status</option>
        <option value="1" @selected(request('active') === '1')>Aktif</option>
        <option value="0" @selected(request('active') === '0')>Nonaktif</option>
    </select>
    <button class="btn-soft"><x-icon name="sliders-horizontal" class="size-4" /> Terapkan</button>
    @if (request()->hasAny(['search', 'category', 'active']))<a href="{{ route('products.index') }}" class="btn-ghost"><x-icon name="rotate-ccw" class="size-4" /></a>@endif
</form>

<section class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[860px]">
            <thead class="bg-tint"><tr>
                <th class="th">Kode Produk</th><th class="th">Nama Produk</th><th class="th">Kategori</th><th class="th">Total Stok</th><th class="th">Status Ledger</th><th class="th text-right">Aksi</th>
            </tr></thead>
            <tbody class="divide-y divide-line/60">
                @forelse ($products as $p)
                    @php $stock = $p->total_stock; $pct = min(100, $p->min_stock ? round($stock / ($p->min_stock * 4) * 100) : 100); @endphp
                    <tr class="hover:bg-canvas {{ $p->is_active ? '' : 'opacity-60' }}">
                        <td class="td"><p class="font-mono text-xs font-bold text-navy">{{ $p->sku }}</p><p class="text-[11px] text-slate">{{ $p->brand }}</p></td>
                        <td class="td max-w-xs"><p class="font-semibold leading-snug">{{ $p->name }}</p>
                            <p class="mt-0.5 text-xs text-slate">{{ $p->size }}@if ($p->bpom_number) · BPOM {{ $p->bpom_number }}@endif</p></td>
                        <td class="td"><x-badge tone="blue">{{ $p->category }}</x-badge></td>
                        <td class="td w-52">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-display text-base font-extrabold text-navy">{{ number_format($stock) }} <span class="text-xs font-medium text-slate">{{ $p->unit }}</span></span>
                                <x-badge :tone="$p->isLowStock() ? 'amber' : 'green'">{{ $p->isLowStock() ? 'Menipis' : 'Aman' }}</x-badge>
                            </div>
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-tint-2"><div class="h-full rounded-full {{ $p->isLowStock() ? 'bg-gold' : 'bg-navy' }}" style="width: {{ $pct }}%"></div></div>
                        </td>
                        <td class="td"><div class="space-y-1.5"><x-onchain :status="$p->onchain_status" /><div><x-hash :value="$p->onchain_tx_hash" /></div></div></td>
                        <td class="td">
                            <div class="flex items-center justify-end gap-1">
                                <a href="{{ route('batches.index', ['product_id' => $p->id]) }}" class="grid size-8 place-items-center rounded-lg text-slate hover:bg-tint-2 hover:text-navy-2" title="Lihat batch"><x-icon name="eye" class="size-4" /></a>
                                @if ($isAdmin)
                                    @if ($live && ! $p->isOnchain())
                                        <button type="button" data-chain='@json(['steps' => \App\Services\Chain\ChainSteps::forProduct($p)])' class="btn-soft btn-sm">Daftarkan on-chain</button>
                                    @endif
                                    <a href="{{ route('products.edit', $p) }}" class="grid size-8 place-items-center rounded-lg text-slate hover:bg-tint-2 hover:text-navy-2" title="Ubah"><x-icon name="pencil" class="size-4" /></a>
                                    <form method="POST" action="{{ route('products.destroy', $p) }}" onsubmit="return confirm('Hapus produk {{ $p->sku }}?')">@csrf @method('DELETE')
                                        <button class="grid size-8 place-items-center rounded-lg text-slate hover:bg-bad-bg hover:text-bad" title="Hapus"><x-icon name="trash-2" class="size-4" /></button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="td py-12 text-center text-slate">Tidak ada produk yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($products->hasPages())<div class="border-t border-line/60 p-4">{{ $products->links() }}</div>@endif
</section>

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="card p-6 lg:col-span-2">
        <div class="flex items-center gap-2"><x-icon name="shield-check" class="size-5 text-navy-2" />
            <h2 class="font-display text-lg font-extrabold text-navy">Alur Pencatatan Produk ke Ledger</h2></div>
        <div class="mt-5 grid gap-3 rounded-xl bg-tint p-4 sm:grid-cols-3">
            @foreach ([['1', 'clipboard-check', 'Pendaftaran SKU', 'Admin menyimpan produk di database.'], ['2', 'wallet', 'Tanda tangan', $live ? 'Admin menandatangani di MetaMask.' : 'Mode simulasi: dicatat otomatis.'], ['3', 'database', 'Tercatat on-chain', 'ID produk tersimpan di smart contract.']] as [$n, $ic, $t, $d])
                <div><p class="text-[10px] font-bold uppercase tracking-wider text-navy-2">Langkah {{ $n }}</p>
                    <p class="mt-1 flex items-center gap-2 font-semibold text-ink"><x-icon :name="$ic" class="size-4 text-navy-2" /> {{ $t }}</p>
                    <p class="mt-1 text-xs text-slate">{{ $d }}</p></div>
            @endforeach
        </div>
        <p class="mt-4 font-mono text-[11px] text-slate">Contract: {{ config('skinventory.contract_address') }}</p>
    </section>
    <section class="card p-6">
        <h2 class="font-display text-lg font-extrabold text-navy">Distribusi Stok per Kategori</h2>
        <div class="mt-4 space-y-3.5">
            @forelse ($categoryShare as $c)
                <div><div class="mb-1 flex justify-between text-xs font-semibold"><span>{{ $c['name'] }}</span><span class="text-slate">{{ $c['pct'] }}%</span></div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-tint-2"><div class="h-full rounded-full bg-navy" style="width: {{ $c['pct'] }}%"></div></div></div>
            @empty<p class="text-sm text-slate">Belum ada stok.</p>@endforelse
        </div>
    </section>
</div>
@endsection
