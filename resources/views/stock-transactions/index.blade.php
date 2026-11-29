@extends('layouts.app')
@section('title', 'Riwayat Transaksi')

@section('content')
<x-page-head eyebrow="Audit Protocol · Ledger Stok" title="Riwayat Transaksi" desc="Log audit komprehensif transaksi inventaris. Catatan bersifat append-only dan tidak dapat diubah dari aplikasi.">
    <div class="card flex items-center gap-5 px-5 py-3">
        <div class="flex items-center gap-3"><x-icon name="shield-check" class="size-6 text-navy-2" />
            <div><p class="text-[10px] font-bold uppercase tracking-wider text-slate">Total Transaksi</p><p class="font-display text-xl font-extrabold text-navy">{{ number_format($total) }}</p></div></div>
        <div class="flex items-center gap-3 border-l border-line pl-5"><x-icon name="lock" class="size-6 text-ok" />
            <div><p class="text-[10px] font-bold uppercase tracking-wider text-slate">On-Chain</p><p class="font-display text-xl font-extrabold text-ok">{{ $confirmed }}/{{ $total }}</p></div></div>
    </div>
</x-page-head>

<form method="GET" class="card grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_1fr_auto]">
    <div><label class="label">Jenis Transaksi</label>
        <select name="type" class="select"><option value="">Semua Jenis</option>@foreach (\App\Models\StockTransaction::LABELS as $k => $l)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div><label class="label">Dari Tanggal</label><input type="date" name="from" value="{{ request('from') }}" class="input"></div>
    <div><label class="label">Sampai Tanggal</label><input type="date" name="to" value="{{ request('to') }}" class="input"></div>
    <div><label class="label">Status Verifikasi</label>
        <select name="status" class="select"><option value="">Semua Status</option><option value="confirmed" @selected(request('status') === 'confirmed')>Tercatat on-chain</option><option value="simulated" @selected(request('status') === 'simulated')>Simulasi</option></select></div>
    <div class="flex items-end gap-2"><button class="btn-soft">Terapkan</button><a href="{{ route('stock-transactions.index') }}" class="btn-ghost" title="Reset"><x-icon name="rotate-ccw" class="size-4" /></a></div>
    <div class="relative sm:col-span-2 lg:col-span-4"><x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-mute" />
        <input name="search" value="{{ request('search') }}" class="input !pl-10" placeholder="Cari ID transaksi, tx hash, batch, atau produk…"></div>
    @if (auth()->user()->canViewReports())<a href="{{ route('stock-transactions.export', request()->query()) }}" class="btn-primary"><x-icon name="download" class="size-4" /> Unduh Log Audit (CSV)</a>@endif
</form>

<section class="card mt-4 overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 bg-tint px-5 py-3 text-xs font-semibold text-ink">
        <span class="flex items-center gap-2"><i class="size-2 rounded-full {{ $chain['online'] ? 'bg-emerald-500' : 'bg-gold' }}"></i> {{ $chain['online'] ? 'Ledger Konsensus Aktif' : (config('skinventory.mode') === 'live' ? 'Node tidak terhubung' : 'Ledger Mode Simulasi') }}
            @if ($chain['online'])<span class="font-mono font-normal text-slate">| Blok terbaru #{{ number_format($chain['block']) }}</span>@endif</span>
        <span class="font-normal text-slate">Menampilkan {{ $transactions->count() }} dari {{ number_format($transactions->total()) }} baris audit</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[980px]">
            <thead><tr><th class="th">ID Transaksi</th><th class="th">Jenis</th><th class="th">Nama Produk</th><th class="th">Batch</th><th class="th text-right">Jumlah</th><th class="th text-right">Saldo</th><th class="th">Tanggal &amp; Waktu</th><th class="th">Status Blockchain</th><th class="th text-right">Aksi</th></tr></thead>
            <tbody class="divide-y divide-line/60">
                @forelse ($transactions as $t)
                    <tr class="hover:bg-canvas">
                        <td class="td"><span class="flex items-center gap-2 font-mono text-xs font-bold text-navy"><x-icon name="fingerprint" class="size-4 text-mute" />{{ $t->transaction_code }}</span></td>
                        <td class="td"><x-tx-type :tx="$t" /></td>
                        <td class="td max-w-[14rem]"><p class="font-semibold leading-snug">{{ $t->batch->product->name }}</p>@if ($t->notes)<p class="mt-0.5 truncate text-xs text-slate" title="{{ $t->notes }}">{{ $t->notes }}</p>@endif</td>
                        <td class="td"><span class="rounded bg-tint-2 px-2 py-1 font-mono text-[11px] text-navy-2">{{ $t->batch->batch_code }}</span></td>
                        <td class="td text-right"><x-qty :tx="$t" /></td>
                        <td class="td text-right font-mono text-sm text-slate">{{ number_format($t->balance_after) }}</td>
                        <td class="td text-sm"><p class="font-semibold">{{ $t->occurred_at->translatedFormat('d M Y') }}</p><p class="text-xs text-slate">{{ $t->occurred_at->format('H:i') }} WIB</p></td>
                        <td class="td"><x-onchain :status="$t->onchain_status" />@if ($t->block_number)<p class="mt-1 font-mono text-[10px] text-slate">Blok #{{ number_format($t->block_number) }}</p>@endif</td>
                        <td class="td text-right">
                            @if (auth()->user()->isAuditor())
                                <a href="{{ route('verification.index', ['q' => $t->blockchain_tx_hash && $t->isConfirmed() ? $t->blockchain_tx_hash : $t->transaction_code]) }}" class="btn-soft btn-sm"><x-icon name="eye" class="size-3.5" /> Verifikasi</a>
                            @else
                                <a href="{{ route('tracking.index', ['code' => $t->batch->batch_code]) }}" class="btn-soft btn-sm"><x-icon name="eye" class="size-3.5" /> Lacak Batch</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="td py-12 text-center text-slate">Tidak ada transaksi yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($transactions->hasPages())<div class="border-t border-line/60 p-4">{{ $transactions->links() }}</div>@endif
</section>
@endsection
