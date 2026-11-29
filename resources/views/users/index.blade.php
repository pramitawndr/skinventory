@extends('layouts.app')
@section('title', 'Manajemen Pengguna')

@section('content')
@php $live = config('skinventory.mode') === 'live'; $me = auth()->user(); @endphp
<x-page-head eyebrow="Otorisasi Khusus · Akses Admin" title="Manajemen Pengguna & Otorisasi Role" desc="Kelola akun, role (Admin, Petugas Gudang, Auditor/Manajer), hak akses, dan alamat wallet MetaMask. Wallet harus terdaftar di smart contract agar dapat menulis ke blockchain.">
    <a href="{{ route('users.create') }}" class="btn-primary"><x-icon name="user-plus" class="size-4" /> Tambah Pengguna</a>
</x-page-head>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <x-stat label="Total Pengguna" :value="$total" icon="users" sub="Seluruh akun terdaftar" />
    <x-stat label="Admin" :value="($counts['admin'] ?? 0).' Akun'" icon="clipboard-check" sub="Kelola produk, batch & hak akses" />
    <x-stat label="Petugas Gudang" :value="($counts['petugas'] ?? 0).' Akun'" icon="warehouse" sub="Mencatat stok & mengajukan penyesuaian" />
    <x-stat label="Auditor / Manajer" :value="($counts['auditor'] ?? 0).' Akun'" icon="shield-check" sub="Menyetujui penyesuaian & verifikasi" />
</div>

<section class="mt-6 flex items-start gap-4 rounded-2xl bg-navy p-5 text-white">
    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-white/10"><x-icon name="key" /></span>
    <div class="text-sm leading-relaxed"><p class="font-display text-base font-extrabold">Kontrol Akses Smart Contract</p>
        <p class="mt-1 text-white/70">Penulisan data blockchain dibatasi modifier <code class="font-mono text-gold">onlyAuditor</code> pada kontrak. Semua aktor login dan menandatangani dengan wallet, jadi wallet setiap pengguna didaftarkan lewat <code class="font-mono text-gold">addAuditor()</code> (tombol Daftarkan). Pembagian tugas Admin / Petugas Gudang / Auditor dijaga oleh aplikasi lewat role di database.</p></div>
</section>

<form method="GET" class="card mt-6 flex flex-col gap-3 p-4 lg:flex-row lg:items-center">
    <div class="relative flex-1"><x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-mute" />
        <input name="search" value="{{ request('search') }}" class="input !pl-10" placeholder="Cari nama, dompet (0x…), atau email…"></div>
    <select name="role" class="select lg:w-52"><option value="">Semua Role</option>@foreach (\App\Models\User::ROLES as $k => $l)<option value="{{ $k }}" @selected(request('role') === $k)>{{ $l }}</option>@endforeach</select>
    <select name="status" class="select lg:w-44"><option value="">Semua Status</option><option value="aktif" @selected(request('status') === 'aktif')>Aktif</option><option value="nonaktif" @selected(request('status') === 'nonaktif')>Dinonaktifkan</option></select>
    <button class="btn-soft">Terapkan</button><a href="{{ route('users.index') }}" class="btn-ghost"><x-icon name="rotate-ccw" class="size-4" /></a>
</form>

<section class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto"><table class="w-full min-w-[920px]">
        <thead class="bg-tint"><tr><th class="th">Pengguna</th><th class="th">Alamat Wallet MetaMask</th><th class="th">Role Sistem</th><th class="th">Terdaftar</th><th class="th">Status Akun</th><th class="th">Di Kontrak</th><th class="th text-right">Aksi</th></tr></thead>
        <tbody class="divide-y divide-line/60">
        @forelse ($users as $u)
            <tr class="hover:bg-canvas {{ $u->is_active ? '' : 'opacity-60' }}">
                <td class="td"><div class="flex items-center gap-3"><span class="grid size-10 place-items-center rounded-full bg-tint-3 text-xs font-bold text-navy-2">{{ $u->initials() }}</span>
                    <div><p class="font-semibold">{{ $u->name }} @if ($u->is($me))<span class="text-xs font-normal text-slate">(Anda)</span>@endif</p><p class="text-xs text-slate">{{ $u->email }}</p></div></div></td>
                <td class="td">@if ($u->wallet_address)<x-hash :value="$u->wallet_address" :head="6" :tail="4" :link="false" />@else<span class="text-xs text-mute">Belum diatur</span>@endif</td>
                <td class="td"><x-badge :tone="['auditor' => 'navy', 'admin' => 'amber', 'petugas' => 'blue'][$u->role]">{{ $u->roleLabel() }}</x-badge></td>
                <td class="td text-sm text-slate">{{ $u->created_at->translatedFormat('d M Y') }}</td>
                <td class="td"><x-badge :tone="$u->is_active ? 'green' : 'gray'" dot>{{ $u->is_active ? 'Aktif' : 'Dinonaktifkan' }}</x-badge></td>
                <td class="td">
                    @if (! $u->wallet_address)<span class="text-xs text-mute">—</span>
                    @elseif (! $live)<span class="text-xs text-mute">Simulasi</span>
                    @elseif (($onchain[$u->wallet_address] ?? null) === true)<x-badge tone="green" icon="circle-check">Terdaftar</x-badge>
                    @elseif (($onchain[$u->wallet_address] ?? null) === false)
                        <button type="button" data-chain='@json(['steps' => \App\Services\Chain\ChainSteps::forAuditor($u->wallet_address)])' class="btn-soft btn-sm">Daftarkan</button>
                    @else<span class="text-xs text-mute">Tidak diketahui</span>@endif
                </td>
                <td class="td text-right"><a href="{{ route('users.edit', $u) }}" class="inline-grid size-8 place-items-center rounded-lg text-slate hover:bg-tint-2 hover:text-navy-2" title="Ubah"><x-icon name="pencil" class="size-4" /></a></td>
            </tr>
        @empty<tr><td colspan="7" class="td py-12 text-center text-slate">Tidak ada pengguna yang cocok.</td></tr>@endforelse
        </tbody></table></div>
    @if ($users->hasPages())<div class="border-t border-line/60 p-4">{{ $users->links() }}</div>@endif
</section>

<div class="mt-6 grid gap-4 lg:grid-cols-3">
    @foreach ([
        ['ADMIN', 'Admin', 'clipboard-check', ['Mengelola data produk & batch', 'Mengelola pengguna & hak akses', 'Melihat dashboard, pelacakan, riwayat, laporan'], 'Menandatangani registrasi produk & batch'],
        ['PETUGAS_GUDANG', 'Petugas Gudang', 'warehouse', ['Mencatat stok masuk & stok keluar', 'Mengajukan penyesuaian stok', 'Melihat dashboard, pelacakan & riwayat transaksi'], 'Tidak dapat melihat laporan'],
        ['AUDITOR', 'Auditor / Manajer', 'shield-check', ['Menyetujui/menolak pengajuan penyesuaian', 'Memverifikasi transaksi blockchain', 'Melihat & mengekspor laporan'], 'Menandatangani penyesuaian stok yang disetujui'],
    ] as [$code, $name, $ic, $perms, $note])
        <div class="card p-5"><div class="flex items-center gap-3"><span class="grid size-10 place-items-center rounded-xl bg-tint-2 text-navy-2"><x-icon :name="$ic" /></span><p class="font-mono text-sm font-bold text-navy">{{ $code }}_ROLE</p></div>
            <p class="mt-3 font-semibold text-ink">{{ $name }}</p>
            <ul class="mt-2 space-y-1.5 text-sm text-slate">@foreach ($perms as $p)<li class="flex gap-2"><x-icon name="circle-check" class="mt-0.5 size-4 shrink-0 text-ok" /> {{ $p }}</li>@endforeach</ul>
            <p class="mt-3 border-t border-line/60 pt-3 text-xs text-slate">{{ $note }}</p></div>
    @endforeach
</div>
@endsection
