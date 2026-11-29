@extends('layouts.app')
@php $editing = $product->exists; @endphp
@section('title', $editing ? 'Ubah Produk' : 'Tambah Produk')

@section('content')
<x-page-head eyebrow="Katalog Inventaris Utama" :title="$editing ? 'Ubah Produk' : 'Tambah Produk'" desc="ID produk di smart contract = nomor ID database, sehingga tidak dapat diubah setelah tercatat.">
    <a href="{{ route('products.index') }}" class="btn-ghost">Kembali</a>
</x-page-head>

<form method="POST" action="{{ $editing ? route('products.update', $product) : route('products.store') }}" class="card max-w-3xl space-y-5 p-6 sm:p-8">
    @csrf @if ($editing) @method('PUT') @endif
    <div class="grid gap-5 sm:grid-cols-2">
        <x-field label="Kode SKU" name="sku"><input id="sku" name="sku" class="input font-mono" value="{{ old('sku', $product->sku) }}" required></x-field>
        <x-field label="Kategori" name="category">
            <select id="category" name="category" class="select" required>
                <option value="">Pilih kategori</option>
                @foreach (\App\Models\Product::CATEGORIES as $c)<option @selected(old('category', $product->category) === $c)>{{ $c }}</option>@endforeach
            </select>
        </x-field>
        <x-field label="Nama Produk" name="name" class="sm:col-span-2"><input id="name" name="name" class="input" value="{{ old('name', $product->name) }}" required></x-field>
        <x-field label="Merek" name="brand"><input id="brand" name="brand" class="input" value="{{ old('brand', $product->brand) }}"></x-field>
        <x-field label="Ukuran / Isi" name="size" hint="Contoh: 30ml, 50g"><input id="size" name="size" class="input" value="{{ old('size', $product->size) }}"></x-field>
        <x-field label="Satuan" name="unit"><input id="unit" name="unit" class="input" value="{{ old('unit', $product->unit) }}" required></x-field>
        <x-field label="No. Izin Edar BPOM" name="bpom_number"><input id="bpom_number" name="bpom_number" class="input font-mono" value="{{ old('bpom_number', $product->bpom_number) }}"></x-field>
        <x-field label="Stok Minimum" name="min_stock" hint="Di bawah angka ini produk ditandai Menipis."><input id="min_stock" name="min_stock" type="number" min="0" class="input" value="{{ old('min_stock', $product->min_stock) }}" required></x-field>
        <x-field label="Status" name="is_active">
            <select id="is_active" name="is_active" class="select"><option value="1" @selected(old('is_active', $product->is_active) == 1)>Aktif</option><option value="0" @selected(old('is_active', $product->is_active) == 0)>Nonaktif</option></select>
        </x-field>
        <x-field label="Deskripsi" name="description" class="sm:col-span-2"><textarea id="description" name="description" rows="3" class="textarea">{{ old('description', $product->description) }}</textarea></x-field>
    </div>
    <div class="flex justify-end gap-2 border-t border-line/60 pt-5">
        <a href="{{ route('products.index') }}" class="btn-ghost">Batal</a>
        <button class="btn-primary"><x-icon name="save" class="size-4" /> {{ $editing ? 'Simpan Perubahan' : 'Simpan Produk' }}</button>
    </div>
</form>
@endsection
