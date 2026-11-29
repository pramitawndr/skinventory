<?php

return [
    'accepted' => ':attribute harus disetujui.',
    'after' => ':attribute harus berupa tanggal setelah :date.',
    'after_or_equal' => ':attribute harus berupa tanggal setelah atau sama dengan :date.',
    'before_or_equal' => ':attribute harus berupa tanggal sebelum atau sama dengan :date.',
    'boolean' => ':attribute harus bernilai benar atau salah.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'date' => ':attribute bukan tanggal yang valid.',
    'email' => ':attribute harus berupa alamat email yang valid.',
    'exists' => ':attribute yang dipilih tidak valid.',
    'in' => ':attribute yang dipilih tidak valid.',
    'integer' => ':attribute harus berupa bilangan bulat.',
    'max' => [
        'numeric' => ':attribute maksimal :max.',
        'string' => ':attribute maksimal :max karakter.',
    ],
    'min' => [
        'numeric' => ':attribute minimal :min.',
        'string' => ':attribute minimal :min karakter.',
    ],
    'numeric' => ':attribute harus berupa angka.',
    'regex' => 'Format :attribute tidak valid.',
    'required' => ':attribute wajib diisi.',
    'string' => ':attribute harus berupa teks.',
    'unique' => ':attribute sudah digunakan.',

    'attributes' => [
        'name' => 'Nama', 'email' => 'Email', 'password' => 'Password', 'role' => 'Role', 'wallet_address' => 'Alamat wallet',
        'is_active' => 'Status', 'sku' => 'Kode SKU', 'category' => 'Kategori', 'brand' => 'Merek', 'size' => 'Ukuran', 'unit' => 'Satuan',
        'bpom_number' => 'No. BPOM', 'min_stock' => 'Stok minimum', 'description' => 'Deskripsi', 'product_id' => 'Produk',
        'batch_code' => 'Kode batch', 'manufacturing_date' => 'Tanggal produksi', 'expiry_date' => 'Tanggal kedaluwarsa',
        'initial_stock' => 'Stok awal', 'batch_id' => 'Batch', 'type' => 'Jenis transaksi', 'quantity' => 'Jumlah',
        'transaction_date' => 'Tanggal transaksi', 'location' => 'Lokasi', 'reference' => 'Referensi', 'notes' => 'Catatan/alasan',
        'reviewer_note' => 'Alasan penolakan', 'from' => 'Tanggal awal', 'to' => 'Tanggal akhir',
    ],
];
