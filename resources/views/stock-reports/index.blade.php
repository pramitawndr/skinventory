@extends('layouts.app')
@section('title', 'Transaksi Stok')

@section('content')
@php
    $user = auth()->user();
    $isAuditor = $user->isAuditor();
    $canRecord = $user->canRecordStock();
    $live = config('skinventory.mode') === 'live';
    $isAdjustTab = $tab === 'penyesuaian';
    $titles = ['masuk' => ['Form A: Pencatatan Stok Masuk', 'Penerimaan batch dari pabrik atau maklon. Langsung tercatat tanpa persetujuan.', 'recordStockIn()'],
               'keluar' => ['Form B: Pencatatan Stok Keluar', 'Pengeluaran barang untuk distribusi atau klinik mitra. Langsung tercatat tanpa persetujuan.', 'recordStockOut()'],
               'penyesuaian' => ['Form C: Pengajuan Penyesuaian Stok (Opname)', 'Koreksi selisih hasil pemeriksaan fisik. Alasan wajib diisi dan perlu persetujuan Auditor.', 'adjustStock()']];
    [$formTitle, $formDesc, $method] = $titles[$tab];
    $submit = $isAdjustTab ? 'Ajukan Penyesuaian ke Auditor' : ($live ? 'Kirim Transaksi ke Blockchain (MetaMask)' : 'Catat Transaksi ke Ledger');
    if ($isAuditor) {
        $steps = [['Pengajuan masuk', 'Petugas Gudang mengajukan penyesuaian stok hasil opname.'],
                  ['Periksa pengajuan', 'Auditor memeriksa selisih dan alasan yang diberikan.'],
                  [$live ? 'Tanda tangan' : 'Pencatatan ledger', $live ? 'Setujui lewat MetaMask dari wallet Auditor.' : 'Mode simulasi: penyesuaian dicatat langsung di database.'],
                  ['Saldo diperbarui', 'Jika ditolak, saldo tidak berubah dan alasan penolakan tersimpan.']];
    } elseif ($isAdjustTab) {
        $steps = [['Isi pengajuan', 'Petugas Gudang mengisi selisih hasil stok opname dan alasannya.'],
                  ['Menunggu Auditor', 'Pengajuan masuk antrean persetujuan.'],
                  ['Auditor memutuskan', 'Auditor menyetujui (tanda tangan MetaMask) atau menolak dengan alasan.'],
                  ['Saldo diperbarui', 'Jika disetujui, saldo batch dan riwayat otomatis berubah.']];
    } else {
        $steps = [['Validasi input web', 'Aplikasi memeriksa jumlah, batch, dan saldo sebelum dikirim.'],
                  [$live ? 'Konfirmasi tanda tangan' : 'Pencatatan ledger', $live ? 'MetaMask meminta persetujuan dari wallet Petugas Gudang.' : 'Mode simulasi: transaksi dicatat langsung di database.'],
                  [$live ? 'Diproses jaringan' : 'Saldo diperbarui', $live ? 'Transaksi masuk blok; server memeriksa receipt langsung dari node.' : 'Saldo batch dihitung ulang dari ledger.'],
                  ['Tercatat permanen', 'Riwayat tidak dapat diubah atau dihapus dari aplikasi.']];
    }
    $statusTone = ['pending' => ['amber', 'Menunggu'], 'approved' => ['green', 'Disetujui'], 'rejected' => ['red', 'Ditolak']];
@endphp

<x-page-head eyebrow="EVM Ledger Protocol · Contract {{ \App\Models\User::shorten(config('skinventory.contract_address'), 6, 4) }}" title="Transaksi Stok"
    desc="{{ $isAuditor ? 'Periksa pengajuan penyesuaian stok dari Petugas Gudang, lalu setujui (tanda tangan MetaMask) atau tolak dengan alasan.' : 'Catat stok masuk dan stok keluar langsung ke ledger, atau ajukan penyesuaian stok untuk disetujui Auditor.' }}">
    <span class="card flex items-center gap-2 px-4 py-2.5 text-xs font-semibold text-slate"><x-icon name="history" class="size-4" /> Antrean: <b class="text-navy">{{ $pending }}</b></span>
</x-page-head>

<div class="card mb-6 flex flex-wrap items-center gap-2 p-2">
    @if ($canRecord)
    @foreach (['masuk' => ['Stok Masuk', 'arrow-down-left'], 'keluar' => ['Stok Keluar', 'arrow-up-right'], 'penyesuaian' => ['Penyesuaian Stok', 'sliders-horizontal']] as $k => [$l, $ic])
        <a href="{{ route('stock-reports.index', ['tipe' => $k]) }}" class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition {{ $tab === $k ? 'bg-navy text-white shadow' : 'text-slate hover:bg-tint' }}">
            <x-icon :name="$ic" class="size-4" /> {{ $l }}</a>
    @endforeach
    @else
        <span class="inline-flex items-center gap-2 rounded-xl bg-navy px-4 py-2.5 text-sm font-semibold text-white"><x-icon name="sliders-horizontal" class="size-4" /> Antrean Penyesuaian Stok</span>
    @endif
    <span class="ml-auto hidden items-center gap-2 rounded-lg bg-tint px-3 py-2 font-mono text-[11px] text-slate sm:inline-flex">
        <i class="size-2 rounded-full {{ $chain['online'] ? 'bg-emerald-500' : 'bg-gold' }}"></i>
        {{ $chain['online'] ? 'Blok #'.number_format($chain['block']) : ($live ? 'Node offline' : 'Mode simulasi') }}
    </span>
</div>

<div class="grid gap-6 xl:grid-cols-3">
    @if ($canRecord)
    <form method="POST" action="{{ route('stock-reports.store') }}" class="card space-y-5 p-6 sm:p-8 xl:col-span-2">
        @csrf
        <div class="flex items-start gap-3 border-b border-line/60 pb-5">
            <span class="grid size-10 place-items-center rounded-xl bg-tint-2 text-navy-2"><x-icon name="circle-plus" /></span>
            <div class="flex-1"><h2 class="font-display text-lg font-extrabold text-navy">{{ $formTitle }}</h2><p class="text-sm text-slate">{{ $formDesc }}</p></div>
            <span class="hidden rounded-lg bg-tint px-2.5 py-1 font-mono text-[10px] text-navy-2 sm:block">Method: {{ $method }}</span>
        </div>

        @if ($tab !== 'penyesuaian')<input type="hidden" name="type" value="{{ $tab }}">@endif

        <x-field label="Pilih Produk & Batch" name="batch_id">
            <select id="batch_id" name="batch_id" class="select" required>
                <option value="">— Pilih batch —</option>
                @foreach ($batches as $b)
                    <option value="{{ $b->id }}" @selected(old('batch_id', request('batch')) == $b->id)>{{ $b->batch_code }} · {{ $b->product->name }} (stok {{ number_format($b->quantity) }}, exp {{ $b->expiry_date->format('d/m/Y') }})</option>
                @endforeach
            </select>
        </x-field>

        @if ($tab === 'penyesuaian')
            <x-field label="Arah Penyesuaian" name="type">
                <div class="grid grid-cols-2 gap-3">
                    @foreach (['penyesuaian_naik' => ['Tambah (+)', 'Stok fisik lebih banyak dari catatan'], 'penyesuaian_turun' => ['Kurangi (−)', 'Stok fisik lebih sedikit dari catatan']] as $v => [$l, $d])
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line bg-tint p-3.5 has-[:checked]:border-navy-2 has-[:checked]:bg-white has-[:checked]:ring-2 has-[:checked]:ring-navy-2/20">
                            <input type="radio" name="type" value="{{ $v }}" class="mt-1 accent-[#163a70]" @checked(old('type', 'penyesuaian_turun') === $v)>
                            <span><b class="block text-sm text-ink">{{ $l }}</b><span class="text-xs text-slate">{{ $d }}</span></span>
                        </label>
                    @endforeach
                </div>
            </x-field>
        @endif

        <div class="grid gap-5 sm:grid-cols-2">
            <x-field label="Jumlah (unit)" name="quantity"><input id="quantity" name="quantity" type="number" min="1" class="input" value="{{ old('quantity') }}" required></x-field>
            <x-field label="Tanggal Transaksi Fisik" name="transaction_date"><input id="transaction_date" name="transaction_date" type="date" max="{{ today()->format('Y-m-d') }}" class="input" value="{{ old('transaction_date', today()->format('Y-m-d')) }}"></x-field>
            <x-field label="Lokasi Gudang" name="location"><input id="location" name="location" class="input" value="{{ old('location', 'Gudang Pusat') }}"></x-field>
            <x-field label="No. Surat Jalan / PO" name="reference"><input id="reference" name="reference" class="input" value="{{ old('reference') }}" placeholder="PO#88921"></x-field>
        </div>

        <x-field :label="$tab === 'penyesuaian' ? 'Alasan Penyesuaian (wajib, maks. 200 karakter)' : 'Catatan'" name="notes">
            <textarea id="notes" name="notes" rows="2" maxlength="200" class="textarea" @required($tab === 'penyesuaian')>{{ old('notes') }}</textarea>
        </x-field>

        <div class="flex flex-col gap-3 border-t border-line/60 pt-5 sm:flex-row sm:items-center sm:justify-between">
            <span class="flex items-center gap-2 text-xs text-slate"><x-icon name="shield-check" class="size-4 text-navy-2" />
                {{ $isAdjustTab ? 'Pengajuan tidak mengubah saldo sebelum disetujui Auditor.' : 'Transaksi langsung tercatat dan mengubah saldo batch.' }}</span>
            <button class="btn-primary !px-6"><x-icon name="{{ $isAdjustTab ? 'save' : 'wallet' }}" class="size-4" /> {{ $submit }}</button>
        </div>
    </form>
    @endif

    <aside class="space-y-6 {{ $canRecord ? '' : 'xl:col-span-3 xl:grid xl:grid-cols-2 xl:gap-6 xl:space-y-0' }}">
        <section class="card p-6">
            <h2 class="flex items-center gap-2 font-display text-lg font-extrabold text-navy"><span class="size-2 rounded-full bg-emerald-500"></span> Siklus Eksekusi</h2>
            <ol class="mt-5 space-y-5">
                @foreach ($steps as $i => [$t, $d])
                    <li class="flex gap-3">
                        <span class="grid size-7 shrink-0 place-items-center rounded-full {{ $i === 0 ? 'bg-navy text-white' : 'bg-tint-2 text-navy-2' }} text-xs font-bold">{{ $i + 1 }}</span>
                        <div><p class="text-sm font-bold text-ink">{{ $t }}</p><p class="mt-0.5 text-xs leading-relaxed text-slate">{{ $d }}</p></div>
                    </li>
                @endforeach
            </ol>
        </section>
        <section class="card p-6">
            <h2 class="font-display text-lg font-extrabold text-navy">Ringkasan Pengajuan</h2>
            <div class="mt-4 grid grid-cols-3 gap-3 text-center">
                @foreach ([['Menunggu', $pending, 'text-warn bg-warn-bg'], ['Disetujui', $approved, 'text-ok bg-ok-bg'], ['Ditolak', $rejected, 'text-bad bg-bad-bg']] as [$l, $n, $c])
                    <div class="rounded-xl p-3 {{ $c }}"><p class="font-display text-2xl font-extrabold">{{ $n }}</p><p class="text-[10px] font-bold uppercase tracking-wide">{{ $l }}</p></div>
                @endforeach
            </div>
        </section>
    </aside>
</div>

<section class="card mt-6 overflow-hidden">
    <div class="p-6 pb-4">
        <h2 class="font-display text-xl font-extrabold text-navy">{{ $isAuditor ? 'Antrean & Riwayat Pengajuan Penyesuaian' : 'Status Transaksi & Pengajuan Saya' }}</h2>
        <p class="text-sm text-slate">{{ $isAuditor ? 'Periksa pengajuan Petugas Gudang, lalu setujui untuk mencatat ke ledger/blockchain atau tolak dengan alasan.' : 'Stok masuk/keluar yang Anda catat dan pengajuan penyesuaian beserta status persetujuannya.' }}</p>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[820px]">
            <thead class="bg-tint"><tr><th class="th">Jenis</th><th class="th">Batch / Produk</th><th class="th text-right">Jumlah</th><th class="th">Pelapor</th><th class="th">Catatan</th><th class="th">Status</th>@if ($isAuditor || $live)<th class="th text-right">Aksi</th>@endif</tr></thead>
            <tbody class="divide-y divide-line/60">
                @forelse ($reports as $r)
                    @php $in = in_array($r->type, \App\Models\StockTransaction::INCOMING, true); [$tone, $lbl] = $statusTone[$r->status]; if ($r->status === 'approved' && ! $r->isAdjustment()) { $lbl = 'Tercatat'; }
                         $canApprove = $isAuditor && $r->isAdjustment() && $r->isPending();
                         $canResume = $live && $canRecord && ! $r->isAdjustment() && $r->isPending() && $r->user_id === $user->id; @endphp
                    <tr class="align-top hover:bg-canvas">
                        <td class="td"><x-badge :tone="$in ? 'green' : 'blue'">{{ $r->typeLabel() }}</x-badge></td>
                        <td class="td"><p class="font-mono text-xs font-bold text-navy">{{ $r->batch->batch_code }}</p><p class="text-xs text-slate">{{ $r->batch->product->name }}</p></td>
                        <td class="td text-right font-mono font-semibold {{ $in ? 'text-ok' : 'text-bad' }}">{{ $in ? '+' : '−' }}{{ number_format($r->quantity) }}</td>
                        <td class="td"><p class="text-sm font-semibold">{{ $r->user?->name ?? '—' }}</p><p class="text-xs text-slate">{{ $r->created_at->diffForHumans() }}</p></td>
                        <td class="td max-w-[14rem] text-xs text-slate">{{ $r->notes ?: '—' }}@if ($r->reference)<br><span class="font-mono">{{ $r->reference }}</span>@endif
                            @if ($r->reviewer_note)<br><b class="text-bad">Ditolak: {{ $r->reviewer_note }}</b>@endif</td>
                        <td class="td"><x-badge :tone="$tone" dot>{{ $lbl }}</x-badge>
                            @if ($r->stockTransaction)<div class="mt-1 font-mono text-[10px] text-slate">{{ $r->stockTransaction->transaction_code }}</div>@endif</td>
                        @if ($isAuditor || $live)
                            <td class="td">
                                @if ($canApprove)
                                    <div class="flex flex-col items-end gap-2">
                                        @if ($live)
                                            <button type="button" data-chain='@json(['steps' => \App\Services\Chain\ChainSteps::forReport($r)])' class="btn-primary btn-sm"><x-icon name="wallet" class="size-3.5" /> Setujui &amp; Catat</button>
                                        @else
                                            <form method="POST" action="{{ route('stock-reports.approve', $r) }}">@csrf<button class="btn-primary btn-sm"><x-icon name="check" class="size-3.5" /> Setujui &amp; Catat</button></form>
                                        @endif
                                        <details class="text-right">
                                            <summary class="cursor-pointer text-xs font-semibold text-bad">Tolak…</summary>
                                            <form method="POST" action="{{ route('stock-reports.reject', $r) }}" class="mt-2 flex w-56 flex-col gap-2">@csrf
                                                <input name="reviewer_note" required maxlength="500" class="input !py-2 text-xs" placeholder="Alasan penolakan">
                                                <button class="btn-danger btn-sm">Tolak pengajuan</button></form>
                                        </details>
                                    </div>
                                @elseif ($canResume)
                                    <div class="flex flex-col items-end gap-1">
                                        <button type="button" data-chain='@json(['steps' => \App\Services\Chain\ChainSteps::forReport($r)])' class="btn-primary btn-sm"><x-icon name="wallet" class="size-3.5" /> Lanjutkan di MetaMask</button>
                                        <span class="text-[10px] text-slate">Belum tercatat di blockchain</span>
                                    </div>
                                @else<span class="block text-right text-xs text-slate">{{ $r->isAdjustment() ? $r->reviewer?->name : '' }}</span>@endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="7" class="td py-12 text-center text-slate">{{ $isAuditor ? 'Belum ada pengajuan penyesuaian.' : 'Belum ada transaksi atau pengajuan.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($reports->hasPages())<div class="border-t border-line/60 p-4">{{ $reports->links() }}</div>@endif
</section>
@endsection
