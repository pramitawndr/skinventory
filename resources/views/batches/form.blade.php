@extends('layouts.app')
@php $editing = $batch->exists; $locked = $editing && $batch->onchain_status !== 'pending'; @endphp
@section('title', $editing ? 'Ubah Batch' : 'Tambah Batch')

@section('content')
<x-page-head eyebrow="Konsol Ledger Produksi" :title="$editing ? 'Ubah Batch '.$batch->batch_code : 'Tambah Batch'"
    :desc="$editing ? 'Stok tidak diubah dari sini. Gunakan Transaksi Stok agar setiap perubahan tercatat di ledger.' : 'Menyimpan batch sekaligus mencatat stok awal ke ledger (registerBatch pada smart contract).'">
    <a href="{{ route('batches.index') }}" class="btn-ghost">Kembali</a>
</x-page-head>

<form method="POST" action="{{ $editing ? route('batches.update', $batch) : route('batches.store') }}" class="card max-w-3xl space-y-5 p-6 sm:p-8">
    @csrf @if ($editing) @method('PUT') @endif
    <div class="grid gap-5 sm:grid-cols-2">
        <x-field label="Produk" name="product_id" class="sm:col-span-2">
            <select id="product_id" name="product_id" class="select" required @disabled($locked)>
                <option value="">Pilih produk</option>
                @foreach ($products as $p)<option value="{{ $p->id }}" @selected(old('product_id', $batch->product_id) == $p->id)>{{ $p->sku }} — {{ $p->name }}</option>@endforeach
            </select>
        </x-field>
        <x-field label="Kode Batch" name="batch_code"><input id="batch_code" name="batch_code" class="input font-mono" value="{{ old('batch_code', $batch->batch_code) }}" placeholder="BTH-SRM-2612" required></x-field>
        <x-field label="Stok Awal (unit)" name="initial_stock" :hint="$locked ? 'Terkunci: sudah tercatat di ledger.' : 'Dicatat sebagai transaksi Stok Awal.'">
            <input id="initial_stock" name="initial_stock" type="number" min="1" class="input" value="{{ old('initial_stock', $batch->initial_stock) }}" @disabled($locked) required>
        </x-field>
        <x-field label="Tanggal Produksi" name="manufacturing_date"><input id="manufacturing_date" name="manufacturing_date" type="date" max="{{ today()->format('Y-m-d') }}" class="input" value="{{ old('manufacturing_date', $batch->manufacturing_date?->format('Y-m-d')) }}"></x-field>
        <x-field label="Tanggal Kedaluwarsa" name="expiry_date"><input id="expiry_date" name="expiry_date" type="date" class="input" value="{{ old('expiry_date', $batch->expiry_date?->format('Y-m-d')) }}" required></x-field>
        @if ($editing)
            <x-field label="Status Batch" name="status" hint="Karantina menolak pengajuan stok baru untuk batch ini.">
                <select id="status" name="status" class="select">@foreach (['aktif' => 'Aktif', 'karantina' => 'Karantina', 'nonaktif' => 'Nonaktif'] as $k => $l)<option value="{{ $k }}" @selected(old('status', $batch->status) === $k)>{{ $l }}</option>@endforeach</select>
            </x-field>
        @endif
    </div>
    <div class="flex justify-end gap-2 border-t border-line/60 pt-5">
        <a href="{{ route('batches.index') }}" class="btn-ghost">Batal</a>
        <button class="btn-primary"><x-icon name="save" class="size-4" /> {{ $editing ? 'Simpan Perubahan' : 'Simpan & Catat Stok Awal' }}</button>
    </div>
</form>
@endsection
