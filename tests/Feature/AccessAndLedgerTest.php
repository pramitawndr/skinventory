<?php

use App\Models\Batch;
use App\Models\Product;
use App\Models\StockReport;
use App\Models\StockTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->auditor = User::where('role', 'auditor')->first();
    $this->admin = User::where('role', 'admin')->first();
    $this->petugas = User::where('role', 'petugas')->first();
    $this->batch = Batch::where('batch_code', 'BTH-TNR-2403')->first(); // stok awal 600 + 250 masuk = 850
});

// ------------------------------------------------------------------ hak akses (sesuai use case)
it('admin: kelola produk, batch, dan pengguna; tidak boleh mencatat stok atau menyetujui', function () {
    $this->actingAs($this->admin);
    $this->get('/products/create')->assertOk();
    $this->get('/batches/create')->assertOk();
    $this->get('/users')->assertOk();
    $this->get('/reports')->assertOk();
    $this->get('/stock-transactions')->assertForbidden();
    $this->post('/stock-transactions', [])->assertForbidden();
    $this->post('/stock-reports/1/approve')->assertForbidden();
    $this->get('/verification')->assertForbidden();
});

it('petugas gudang: mencatat stok & mengajukan penyesuaian; tidak boleh kelola data, pengguna, laporan, verifikasi', function () {
    $this->actingAs($this->petugas);
    $this->get('/stock-transactions')->assertOk();
    $this->get('/products/create')->assertForbidden();
    $this->get('/batches/create')->assertForbidden();
    $this->get('/users')->assertForbidden();
    $this->get('/reports')->assertForbidden();
    $this->get('/reports/export')->assertForbidden();
    $this->get('/verification')->assertForbidden();
    $this->post('/stock-reports/1/approve')->assertForbidden();
    $this->post('/stock-reports/1/reject', ['reviewer_note' => 'x'])->assertForbidden();
});

it('auditor: menyetujui/menolak penyesuaian, laporan, verifikasi; tidak boleh kelola data atau mencatat stok', function () {
    $this->actingAs($this->auditor);
    $this->get('/stock-transactions')->assertOk();
    $this->get('/reports')->assertOk();
    $this->get('/verification')->assertOk();
    $this->post('/stock-transactions', ['batch_id' => $this->batch->id, 'type' => 'masuk', 'quantity' => 1])->assertForbidden();
    $this->get('/products/create')->assertForbidden();
    $this->get('/batches/create')->assertForbidden();
    $this->get('/users')->assertForbidden();
});

// ------------------------------------------------------------------ stok masuk/keluar: dicatat langsung oleh Petugas
it('petugas mencatat stok masuk langsung (mode simulasi) tanpa antrean persetujuan', function () {
    $this->actingAs($this->petugas)->post('/stock-transactions', [
        'batch_id' => $this->batch->id, 'type' => 'masuk', 'quantity' => 100, 'notes' => 'PO#1',
    ])->assertRedirect();

    $tx = StockTransaction::latest('id')->first();
    expect($this->batch->fresh()->quantity)->toBe(950)
        ->and($tx->type)->toBe('masuk')->and($tx->balance_after)->toBe(950)
        ->and($tx->user_id)->toBe($this->petugas->id)
        ->and($tx->actor_wallet)->toBe(strtolower($this->petugas->wallet_address))
        ->and(StockReport::latest('id')->first()->status)->toBe('approved');
});

it('petugas mencatat stok keluar langsung', function () {
    $this->actingAs($this->petugas)->post('/stock-transactions', ['batch_id' => $this->batch->id, 'type' => 'keluar', 'quantity' => 50]);
    expect($this->batch->fresh()->quantity)->toBe(800)->and(StockReport::latest('id')->first()->status)->toBe('approved');
});

// ------------------------------------------------------------------ penyesuaian: pengajuan -> persetujuan Auditor
it('pengajuan penyesuaian tidak mengubah saldo sampai Auditor menyetujui', function () {
    $this->actingAs($this->petugas)->post('/stock-transactions', [
        'batch_id' => $this->batch->id, 'type' => 'penyesuaian_turun', 'quantity' => 5, 'notes' => 'Botol pecah saat bongkar muat',
    ])->assertRedirect();

    $report = StockReport::latest('id')->first();
    expect($report->status)->toBe('pending')->and($this->batch->fresh()->quantity)->toBe(850);

    $this->actingAs($this->auditor)->post("/stock-reports/{$report->id}/approve")->assertRedirect();

    $tx = StockTransaction::latest('id')->first();
    expect($this->batch->fresh()->quantity)->toBe(845)
        ->and($tx->type)->toBe('penyesuaian_turun')->and($tx->balance_after)->toBe(845)
        ->and($tx->user_id)->toBe($this->petugas->id)                       // penanggung jawab = pengaju
        ->and($tx->actor_wallet)->toBe(strtolower($this->auditor->wallet_address)) // penanda tangan = Auditor
        ->and($report->fresh()->status)->toBe('approved')
        ->and($report->fresh()->reviewed_by)->toBe($this->auditor->id);
});

it('persetujuan ganda tidak menggandakan penyesuaian', function () {
    $this->actingAs($this->petugas)->post('/stock-transactions', ['batch_id' => $this->batch->id, 'type' => 'penyesuaian_naik', 'quantity' => 10, 'notes' => 'Ditemukan di rak lain']);
    $report = StockReport::latest('id')->first();

    $this->actingAs($this->auditor);
    $this->post("/stock-reports/{$report->id}/approve");
    $this->post("/stock-reports/{$report->id}/approve")->assertStatus(422);

    expect($this->batch->fresh()->quantity)->toBe(860);
});

it('penolakan tidak mengubah saldo dan wajib beralasan', function () {
    $this->actingAs($this->petugas)->post('/stock-transactions', ['batch_id' => $this->batch->id, 'type' => 'penyesuaian_turun', 'quantity' => 5, 'notes' => 'Selisih opname']);
    $report = StockReport::latest('id')->first();

    $this->actingAs($this->auditor)->post("/stock-reports/{$report->id}/reject", [])->assertSessionHasErrors('reviewer_note');
    $this->post("/stock-reports/{$report->id}/reject", ['reviewer_note' => 'Dokumen opname tidak lengkap'])->assertRedirect();

    expect($report->fresh()->status)->toBe('rejected')->and($this->batch->fresh()->quantity)->toBe(850);
});

it('auditor tidak dapat menyetujui atau menolak stok masuk/keluar (bukan penyesuaian)', function () {
    $report = StockReport::create(['batch_id' => $this->batch->id, 'user_id' => $this->petugas->id, 'type' => 'masuk', 'quantity' => 10, 'status' => 'pending']);

    $this->actingAs($this->auditor);
    $this->post("/stock-reports/{$report->id}/approve")->assertStatus(422);
    $this->post("/stock-reports/{$report->id}/reject", ['reviewer_note' => 'x'])->assertStatus(422);

    expect($report->fresh()->status)->toBe('pending')->and($this->batch->fresh()->quantity)->toBe(850);
});

// ------------------------------------------------------------------ aturan yang sama dengan kontrak
it('stok keluar melebihi saldo ditolak', function () {
    $this->actingAs($this->petugas)->post('/stock-transactions', ['batch_id' => $this->batch->id, 'type' => 'keluar', 'quantity' => 9999])
        ->assertSessionHasErrors('quantity');
    expect(StockReport::where('quantity', 9999)->exists())->toBeFalse();
});

it('penyesuaian wajib beralasan dan maksimal 200 karakter', function () {
    $this->actingAs($this->petugas);
    $base = ['batch_id' => $this->batch->id, 'type' => 'penyesuaian_turun', 'quantity' => 3];
    $this->post('/stock-transactions', $base)->assertSessionHasErrors('notes');
    $this->post('/stock-transactions', $base + ['notes' => str_repeat('x', 201)])->assertSessionHasErrors('notes');
    $this->post('/stock-transactions', $base + ['notes' => 'Botol pecah saat bongkar muat']);
    expect(StockReport::latest('id')->first()->status)->toBe('pending')->and($this->batch->fresh()->quantity)->toBe(850);
});

it('batch karantina, kedaluwarsa (untuk stok masuk), atau jumlah 0 ditolak', function () {
    $this->actingAs($this->petugas);
    $this->batch->update(['status' => 'karantina']);
    $this->post('/stock-transactions', ['batch_id' => $this->batch->id, 'type' => 'masuk', 'quantity' => 1])->assertSessionHasErrors('batch_id');

    $expired = Batch::where('batch_code', 'BTH-MST-2311')->first();
    $this->post('/stock-transactions', ['batch_id' => $expired->id, 'type' => 'masuk', 'quantity' => 1])->assertSessionHasErrors('batch_id');

    $this->post('/stock-transactions', ['batch_id' => Batch::where('batch_code', 'BTH-SRM-2401')->value('id'), 'type' => 'masuk', 'quantity' => 0])->assertSessionHasErrors('quantity');
});

// ------------------------------------------------------------------ ledger
it('membuat batch mencatat stok awal pada ledger (saldo dapat ditelusuri)', function () {
    $this->actingAs($this->admin)->post('/batches', [
        'product_id' => 1, 'batch_code' => 'BTH-NEW-1', 'manufacturing_date' => today()->subDay()->format('Y-m-d'),
        'expiry_date' => today()->addYear()->format('Y-m-d'), 'initial_stock' => 300,
    ])->assertRedirect(route('batches.index'));

    $b = Batch::where('batch_code', 'BTH-NEW-1')->first();
    $tx = $b->transactions()->first();
    expect($b->quantity)->toBe(300)->and($tx->type)->toBe('awal')->and($tx->balance_after)->toBe(300)->and($b->onchain_status)->toBe('simulated');
});

it('saldo batch selalu sama dengan penjumlahan ledger', function () {
    foreach (Batch::all() as $b) {
        $sum = $b->transactions->sum(fn ($t) => $t->signedQuantity());
        expect($sum)->toBe($b->quantity, "Batch {$b->batch_code}");
    }
});

it('ledger tidak dapat diubah atau dihapus', function () {
    $tx = StockTransaction::first();
    expect(fn () => $tx->update(['quantity' => 1]))->toThrow(LogicException::class);
    expect(fn () => $tx->delete())->toThrow(LogicException::class);
    expect(fn () => $tx->batch->delete())->toThrow(Illuminate\Database\QueryException::class); // FK restrict
});

it('produk/batch yang sudah punya riwayat tidak dapat dihapus', function () {
    $this->actingAs($this->admin);
    $this->delete('/products/1')->assertSessionHas('error');
    $this->delete('/batches/'.$this->batch->id)->assertSessionHas('error');
    expect(Product::find(1))->not->toBeNull()->and(Batch::find($this->batch->id))->not->toBeNull();
});

// ------------------------------------------------------------------ akun
it('akun nonaktif tidak bisa login dan langsung dikeluarkan', function () {
    $dimas = User::where('email', 'dimas.pratama@skinventory.id')->first();
    $this->post('/login', ['email' => $dimas->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->actingAs($this->petugas);
    $this->petugas->update(['is_active' => false]);
    $this->get('/dashboard')->assertRedirect('/login');
});

it('login berhasil dan salah password ditolak', function () {
    $this->post('/login', ['email' => 'auditor@skinventory.id', 'password' => 'salah'])->assertSessionHasErrors('email');
    $this->post('/login', ['email' => 'auditor@skinventory.id', 'password' => 'password'])->assertRedirect('/dashboard');
});

it('admin tidak dapat menurunkan role atau menonaktifkan akunnya sendiri', function () {
    $this->actingAs($this->admin)->put("/users/{$this->admin->id}", [
        'name' => $this->admin->name, 'email' => $this->admin->email, 'role' => 'petugas', 'is_active' => 0, 'wallet_address' => $this->admin->wallet_address,
    ])->assertSessionHasErrors('role');
    expect($this->admin->fresh()->role)->toBe('admin');
});

it('admin dapat mengubah nama pengguna', function () {
    $this->actingAs($this->admin)->put("/users/{$this->petugas->id}", [
        'name' => 'Nama Baru', 'email' => $this->petugas->email, 'role' => 'petugas', 'is_active' => 1, 'wallet_address' => $this->petugas->wallet_address,
    ])->assertRedirect(route('users.index'));
    expect($this->petugas->fresh()->name)->toBe('Nama Baru');
});

it('wallet harus berformat benar dan unik', function () {
    $this->actingAs($this->admin);
    $payload = ['name' => 'X', 'email' => 'x@y.id', 'password' => 'password1', 'role' => 'petugas', 'is_active' => 1];
    $this->post('/users', $payload + ['wallet_address' => '0x123'])->assertSessionHasErrors('wallet_address');
    $this->post('/users', $payload + ['wallet_address' => $this->admin->wallet_address])->assertSessionHasErrors('wallet_address');
});

// ------------------------------------------------------------------ laporan & ekspor
it('ekspor CSV berfungsi dan menetralkan rumus', function () {
    Product::find(1)->update(['name' => '=HYPERLINK("http://x")']);
    $res = $this->actingAs($this->auditor)->get('/products/export');
    $res->assertOk();
    expect($res->streamedContent())->toContain("'=HYPERLINK");
});

it('laporan stok: saldo akhir sama dengan total saldo batch', function () {
    $this->actingAs($this->auditor);
    $res = $this->get('/reports?from='.today()->subYear()->format('Y-m-d'))->assertOk();
    $total = Batch::sum('quantity');
    $res->assertSee(number_format($total));
    $this->get('/reports/export?tab=stok&from='.today()->subYear()->format('Y-m-d'))->assertOk();
    $this->get('/reports/export?tab=pergerakan')->assertOk();
    $this->get('/reports/export?tab=kedaluwarsa')->assertOk();
});
