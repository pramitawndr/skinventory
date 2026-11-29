@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
@php
    $barTones = ['bg-navy', 'bg-navy-2', 'bg-[#2a5aa5]', 'bg-[#8fb0e6]', 'bg-[#c3d5f2]', 'bg-gold'];
    $user = auth()->user();
@endphp

<div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
    <div class="max-w-2xl">
        <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-slate">
            <span class="eyebrow">Gudang Utama · Jakarta Pusat</span>
            @if ($chain['online'])
                <span class="flex items-center gap-1 text-ok"><x-icon name="circle-check" class="size-3.5" /> Sinkron dengan kontrak</span>
            @elseif (config('skinventory.mode') === 'live')
                <span class="flex items-center gap-1 text-bad"><x-icon name="triangle-alert" class="size-3.5" /> Node tidak terhubung</span>
            @else
                <span class="flex items-center gap-1 text-warn"><x-icon name="triangle-alert" class="size-3.5" /> Mode simulasi</span>
            @endif
        </div>
        <h1 class="mt-2 font-display text-3xl font-extrabold tracking-tight text-navy sm:text-4xl">Ringkasan Operasional Inventaris</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate">Pemantauan stok kosmetik secara terdesentralisasi, audit integritas batch kedaluwarsa, dan pencatatan transaksi terverifikasi secara on-chain.</p>
    </div>
    <div class="card flex items-center gap-4 p-4">
        <div>
            <p class="text-[10px] font-bold uppercase tracking-wider text-slate">{{ $chain['online'] ? 'Blok terakhir' : 'Menunggu persetujuan' }}</p>
            <p class="font-mono text-lg font-bold text-navy">{{ $chain['online'] ? '#'.number_format($chain['block']) : $pendingReports }}</p>
        </div>
        @if ($user->canRecordStock())
            <a href="{{ route('stock-reports.index') }}" class="btn-primary"><x-icon name="circle-plus" class="size-4" /> Transaksi Baru</a>
        @endif
    </div>
</div>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-stat label="Total SKU Terdaftar" :value="$totalSku" icon="package" sub="Produk aktif dalam katalog" />
    <x-stat label="Total Volume Stok Fisik" :value="number_format($totalUnits)" icon="boxes" sub="Unit di seluruh batch" />
    <x-stat label="Batch Tercatat" :value="$registeredBatches" icon="qr-code"
        :sub="$confirmedBatches.' terverifikasi on-chain'" />
    <x-stat label="Perlu Tindakan Kritis" :value="$criticalBatches" icon="triangle-alert" tone="amber"
        :sub="'Batch < '.config('skinventory.critical_days').' hari kedaluwarsa'" />
</div>

<div class="mt-6 grid gap-6 xl:grid-cols-3">
    {{-- Distribusi kategori --}}
    <section class="card p-6 xl:col-span-2">
        <p class="text-[10px] font-bold uppercase tracking-wider text-navy-2">Kapasitas & Alokasi SKU</p>
        <h2 class="mt-1 font-display text-xl font-extrabold text-navy">Distribusi Kategori Formulasi Skincare</h2>
        <div class="mt-6 space-y-5">
            @forelse ($categories as $i => $c)
                <div>
                    <div class="mb-1.5 flex items-center justify-between text-sm">
                        <span class="flex items-center gap-2 font-semibold text-ink"><span class="size-2 rounded-full {{ $barTones[$i % 6] }}"></span>{{ $c['name'] }}</span>
                        <span class="text-slate"><span class="mr-2 text-xs">{{ $c['pct'] }}%</span><b class="font-display text-base text-navy">{{ number_format($c['units']) }}</b> unit</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-tint-2"><div class="h-full rounded-full {{ $barTones[$i % 6] }}" style="width: {{ $c['pct'] }}%"></div></div>
                </div>
            @empty
                <p class="py-8 text-center text-sm text-slate">Belum ada stok tercatat.</p>
            @endforelse
        </div>
    </section>

    {{-- Batch mendekati kedaluwarsa --}}
    <div class="space-y-6">
        <section class="card p-6">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-wider text-navy-2">Peringatan Kualitas</p>
                    <h2 class="font-display text-xl font-extrabold text-navy">Batch Mendekati Kedaluwarsa</h2>
                </div>
                @if ($soonCount)<x-badge tone="amber">{{ $soonCount }} perlu audit</x-badge>@endif
            </div>
            <div class="mt-4 space-y-3">
                @forelse ($soonBatches as $i => $b)
                    <div class="rounded-xl bg-tint p-3.5">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-navy">{{ $b->batch_code }}</span>
                                    <x-badge tone="amber">Sisa {{ $b->daysLeft() }} hari</x-badge>
                                </div>
                                <p class="mt-1 truncate text-sm text-ink">{{ $b->product->name }}</p>
                            </div>
                            <div class="text-right"><p class="font-display text-lg font-extrabold text-navy">{{ number_format($b->quantity) }}</p><p class="text-[10px] text-slate">unit sisa</p></div>
                        </div>
                        <div class="mt-2 flex items-center justify-between text-xs text-slate">
                            <span class="flex items-center gap-1"><x-icon name="calendar" class="size-3.5" /> {{ $b->expiry_date->translatedFormat('d M Y') }}</span>
                            @if ($user->isAdmin())
                                <form method="POST" action="{{ route('batches.quarantine', $b) }}">@csrf
                                    <button class="font-semibold text-navy-2 hover:underline">{{ $b->status === 'karantina' ? 'Batalkan karantina' : 'Tandai karantina' }}</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="rounded-xl bg-ok-bg px-4 py-6 text-center text-sm font-medium text-ok">Tidak ada batch yang mendekati kedaluwarsa.</p>
                @endforelse
            </div>
            <a href="{{ route('batches.index', ['status' => 'segera']) }}" class="btn-soft mt-4 w-full"><x-icon name="shield-check" class="size-4" /> Lihat semua batch segera kedaluwarsa</a>
        </section>

        <section class="rounded-2xl bg-navy p-5 text-white">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-gold">Smart Contract Registry</p>
                    <p class="mt-1 font-display text-lg font-extrabold">SkincareInventory.sol</p>
                    <p class="mt-0.5 truncate font-mono text-[11px] text-white/60">{{ \App\Models\User::shorten(config('skinventory.contract_address'), 8, 6) }}</p>
                </div>
                <span class="rounded-full bg-white/10 px-2.5 py-1 font-mono text-[10px] {{ $chain['online'] ? 'text-emerald-300' : 'text-gold' }}">
                    {{ $chain['online'] ? 'Blok #'.number_format($chain['block']) : (config('skinventory.mode') === 'live' ? 'Offline' : 'Simulasi') }}
                </span>
            </div>
        </section>
    </div>
</div>

{{-- Transaksi terkini --}}
<section class="card mt-6 overflow-hidden">
    <div class="flex flex-col gap-1 p-6 pb-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="flex items-center gap-2 font-display text-xl font-extrabold text-navy"><span class="size-2 rounded-full bg-emerald-500"></span> Daftar Transaksi Stok Terkini</h2>
            <p class="mt-1 text-sm text-slate">Catatan penerimaan dan pengeluaran produk yang telah dicatat ke ledger.</p>
        </div>
        <a href="{{ route('stock-transactions.index') }}" class="text-sm font-semibold text-navy-2 hover:underline">Lihat semua ({{ number_format($totalTransactions) }}) →</a>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[720px]">
            <thead class="bg-tint"><tr>
                <th class="th">ID Transaksi</th><th class="th">Jenis</th><th class="th">Produk</th><th class="th text-right">Jumlah</th><th class="th">Waktu</th><th class="th">Validasi</th>
            </tr></thead>
            <tbody class="divide-y divide-line/60">
                @forelse ($recent as $t)
                    <tr class="hover:bg-canvas">
                        <td class="td font-mono text-xs font-semibold text-navy">{{ $t->transaction_code }}</td>
                        <td class="td"><x-tx-type :tx="$t" /></td>
                        <td class="td"><p class="font-semibold">{{ $t->batch->product->name }}</p><p class="font-mono text-[11px] text-slate">{{ $t->batch->batch_code }}</p></td>
                        <td class="td text-right"><x-qty :tx="$t" /></td>
                        <td class="td text-slate">{{ $t->occurred_at->diffForHumans() }}</td>
                        <td class="td"><x-onchain :status="$t->onchain_status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="td py-10 text-center text-slate">Belum ada transaksi.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
