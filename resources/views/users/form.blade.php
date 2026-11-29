@extends('layouts.app')
@php $editing = $user->exists; $self = $editing && $user->is(auth()->user()); @endphp
@section('title', $editing ? 'Ubah Pengguna' : 'Tambah Pengguna')

@section('content')
<x-page-head eyebrow="Otorisasi & Akses" :title="$editing ? 'Ubah Pengguna' : 'Tambah Pengguna'" desc="Wallet wajib pada mode live karena setiap aktor login dan menandatangani dengan wallet. Setelah disimpan, wallet baru perlu didaftarkan ke kontrak (addAuditor).">
    <a href="{{ route('users.index') }}" class="btn-ghost">Kembali</a>
</x-page-head>

<form method="POST" action="{{ $editing ? route('users.update', $user) : route('users.store') }}" class="card max-w-3xl space-y-5 p-6 sm:p-8" autocomplete="off">
    @csrf @if ($editing) @method('PUT') @endif
    <div class="grid gap-5 sm:grid-cols-2">
        <x-field label="Nama Lengkap" name="name"><input id="name" name="name" class="input" value="{{ old('name', $user->name) }}" required></x-field>
        <x-field label="Email" name="email"><input id="email" name="email" type="email" class="input" value="{{ old('email', $user->email) }}" required></x-field>
        <x-field label="Role Sistem" name="role" :hint="$self ? 'Anda tidak dapat mengubah role akun sendiri.' : null">
            <select id="role" name="role" class="select" @disabled($self)>@foreach (\App\Models\User::ROLES as $k => $l)<option value="{{ $k }}" @selected(old('role', $user->role) === $k)>{{ $l }}</option>@endforeach</select>
            @if ($self)<input type="hidden" name="role" value="{{ $user->role }}">@endif
        </x-field>
        <x-field label="Status Akun" name="is_active">
            <select id="is_active" name="is_active" class="select" @disabled($self)><option value="1" @selected(old('is_active', $user->is_active) == 1)>Aktif</option><option value="0" @selected(old('is_active', $user->is_active) == 0)>Dinonaktifkan</option></select>
            @if ($self)<input type="hidden" name="is_active" value="1">@endif
        </x-field>
        <x-field label="Alamat Wallet MetaMask" name="wallet_address" class="sm:col-span-2" hint="Format 0x + 40 karakter hex. Salin dari MetaMask (Account details).">
            <input id="wallet_address" name="wallet_address" class="input font-mono text-[13px]" value="{{ old('wallet_address', $user->wallet_address) }}" placeholder="0x…" spellcheck="false"></x-field>
        <x-field :label="$editing ? 'Password Baru (opsional)' : 'Password'" name="password" class="sm:col-span-2" :hint="$editing ? 'Kosongkan jika tidak diganti.' : 'Minimal 8 karakter.'">
            <input id="password" name="password" type="password" class="input" autocomplete="new-password" @required(! $editing)></x-field>
    </div>
    <div class="flex justify-end gap-2 border-t border-line/60 pt-5"><a href="{{ route('users.index') }}" class="btn-ghost">Batal</a><button class="btn-primary"><x-icon name="save" class="size-4" /> Simpan</button></div>
</form>
@endsection
