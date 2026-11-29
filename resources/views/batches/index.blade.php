@extends('layouts.app')
@section('title', 'Data Batch')

@section('content')
@php $isAdmin = auth()->user()->isAdmin(); $live = config('skinventory.mode') === 'live'; $pctChain = $total ? round($onchain / $total * 100) : 0; @endphp

<x-page-head eyebrow="Konsol Ledger Produksi · EVM Smart Contract" title="Data Batch" desc="Registrasi dan pelacakan batch produksi skincare yang terikat pada smart contract blockchain secara immutable.">
    @if ($live && (auth()->user()->isAdmin() || auth()->user()->isAuditor()))
        <form method="POST" action="{{ route('chain.sync') }}">@csrf<button class="btn-ghost"><x-icon name="refresh-cw" class="size-4" /> Sinkronkan</button></form>
    @endif
    @if ($isAdmin)<a href="{{ route('batches.create') }}" class="btn-primary"><x-icon name="circle-plus" class="size-4" /> Tambah Batch</a>@endif
</x-page-head>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-stat label="Total Batch Terdaftar" :value="number_format($total)" icon="package-check" />
    <x-stat label="Batch Aman" :value="number_format($safe)" icon="shield-check" tone="green" :sub="$total ? round($safe / $total * 100, 1).'% shelf-life stabil' : '—'" />
    <x-stat label="Segera Kedaluwarsa" :value="number_format($soon)" icon="clock" tone="amber" :sub="'< '.config('skinventory.soon_days').' hari masa simpan'" />
    <x-stat label="Konsistensi On-Chain" :value="$pctChain.'%'" icon="link" :sub="$onchain.' dari '.$total.' batch terverifikasi'" />
</div>

<form method="GET" class="card mt-6 flex flex-col gap-3 p-4 lg:flex-row lg:items-center">
    <div class="relative flex-1">
        <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-mute" />
        <input name="search" value="{{ request('search') }}" class="input !pl-10" placeholder="Cari nomor batch atau nama produk…">
    </div>
    <select name="status" class="select lg:w-56">
        <option value="">Semua Status</option>
        @foreach (['aman' => 'Aman', 'segera' => 'Segera Kedaluwarsa', 'expired' => 'Kedaluwarsa', 'karantina' => 'Karantina'] as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach
    </select>
    <select name="product_id" class="select lg:w-64">
        <option value="">Semua Produk</option>
        @foreach ($products as $p)<option value="{{ $p->id }}" @selected(request('product_id') == $p->id)>{{ $p->name }}</option>@endforeach
    </select>
    <button class="btn-soft">Terapkan</button>
    <a href="{{ route('batches.index') }}" class="btn-ghost"><x-icon name="rotate-ccw" class="size-4" /> Reset</a>
</form>

<section class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[900px]">
            <thead class="bg-tint"><tr>
                <th class="th">Kode Batch</th><th class="th">Nama Produk</th><th class="th text-right">Jumlah Stok</th><th class="th">Tgl. Kedaluwarsa</th><th class="th">Status Kondisi</th><th class="th text-right">Aksi Terverifikasi</th>
            </tr></thead>
            <tbody class="divide-y divide-line/60">
                @forelse ($batches as $b)
                    @php $state = $b->expiryState(); $d = $b->daysLeft(); @endphp
                    <tr class="hover:bg-canvas">
                        <td class="td"><p class="font-mono text-xs font-bold text-navy">{{ $b->batch_code }}</p>
                            <div class="mt-1"><x-hash :value="$b->onchain_tx_hash" :head="6" :tail="4" /></div></td>
                        <td class="td max-w-xs"><p class="font-semibold leading-snug">{{ $b->product->name }}</p>
                            <p class="mt-0.5 text-xs text-slate">{{ $b->product->size }}@if ($b->product->bpom_number) · BPOM {{ $b->product->bpom_number }}@endif</p></td>
                        <td class="td text-right"><span class="font-mono text-base font-bold text-navy">{{ number_format($b->quantity) }}</span> <span class="text-xs text-slate">unit</span></td>
                        <td class="td"><p class="font-semibold">{{ $b->expiry_date->translatedFormat('d M Y') }}</p>
                            <p class="text-xs font-medium {{ $state === 'safe' ? 'text-ok' : ($state === 'soon' ? 'text-warn' : 'text-bad') }}">
                                {{ $state === 'expired' ? 'Lewat '.abs($d).' hari' : '≈ '.($d > 60 ? round($d / 30).' bulan' : $d.' hari').' tersisa' }}</p></td>
                        <td class="td">
                            <div class="flex flex-col items-start gap-1.5">
                                @if ($b->status === 'karantina')<x-badge tone="red" dot>Karantina</x-badge>
                                @elseif ($b->status === 'nonaktif')<x-badge tone="gray" dot>Nonaktif</x-badge>
                                @else<x-badge :tone="['safe' => 'green', 'soon' => 'amber', 'expired' => 'red'][$state]" dot>{{ ['safe' => 'Aman', 'soon' => 'Segera Kedaluwarsa', 'expired' => 'Kedaluwarsa'][$state] }}</x-badge>@endif
                                <x-onchain :status="$b->onchain_status" />
                            </div>
                        </td>
                        <td class="td">
                            <div class="flex items-center justify-end gap-1.5">
                                @if ($isAdmin && $live && ! $b->isOnchain())
                                    <button type="button" data-chain='@json(['steps' => \App\Services\Chain\ChainSteps::forBatch($b)])' class="btn-primary btn-sm">Daftarkan on-chain</button>
                                @endif
                                <a href="{{ route('tracking.index', ['code' => $b->batch_code]) }}" class="btn-soft btn-sm"><x-icon name="shield-check" class="size-3.5" /> Detail &amp; Verifikasi</a>
                                @if ($isAdmin)
                                    <a href="{{ route('batches.edit', $b) }}" class="grid size-8 place-items-center rounded-lg text-slate hover:bg-tint-2 hover:text-navy-2" title="Ubah"><x-icon name="pencil" class="size-4" /></a>
                                    @if (! $b->transactions()->exists() && $b->onchain_status !== 'confirmed')
                                        <form method="POST" action="{{ route('batches.destroy', $b) }}" onsubmit="return confirm('Hapus batch {{ $b->batch_code }}?')">@csrf @method('DELETE')
                                            <button class="grid size-8 place-items-center rounded-lg text-slate hover:bg-bad-bg hover:text-bad"><x-icon name="trash-2" class="size-4" /></button></form>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="td py-12 text-center text-slate">Tidak ada batch yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="flex flex-col gap-3 border-t border-line/60 p-4 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-slate">Menampilkan <b class="text-ink">{{ $batches->firstItem() ?? 0 }} - {{ $batches->lastItem() ?? 0 }}</b> dari <b class="text-ink">{{ $batches->total() }}</b> batch</p>
        {{ $batches->links() }}
    </div>
</section>

<section class="card mt-6 flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex items-start gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-tint-2 text-navy-2"><x-icon name="badge-check" /></span>
        <div><p class="font-display font-extrabold text-navy">Integritas Saldo Batch</p>
            <p class="mt-0.5 max-w-xl text-sm text-slate">Saldo setiap batch adalah saldo transaksi terakhir pada ledger. Riwayat tidak dapat diubah atau dihapus dari aplikasi.</p></div>
    </div>
    <span class="rounded-lg bg-tint px-3 py-2 font-mono text-xs text-navy-2">Contract: {{ \App\Models\User::shorten(config('skinventory.contract_address'), 8, 6) }}</span>
</section>
@endsection
