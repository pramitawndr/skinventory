<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;

beforeEach(fn () => $this->seed(DatabaseSeeder::class));

function as_role(string $role): User
{
    return User::where('role', $role)->where('is_active', true)->firstOrFail();
}

it('menolak tamu pada semua halaman data (termasuk /batches)', function (string $uri) {
    $this->get($uri)->assertRedirect('/login');
})->with(['/dashboard', '/products', '/batches', '/stock-transactions', '/transaction-history', '/tracking', '/verification', '/reports', '/users']);

it('menampilkan halaman umum untuk ketiga aktor', function (string $role, string $uri) {
    $this->actingAs(as_role($role))->get($uri)->assertOk();
})->with(['auditor', 'admin', 'petugas'])->with([
    '/dashboard', '/products', '/batches', '/transaction-history', '/tracking', '/tracking?code=BTH-SRM-2401',
]);

it('laporan dapat dilihat & diekspor oleh Admin dan Auditor', function (string $role, string $uri) {
    $this->actingAs(as_role($role))->get($uri)->assertOk();
})->with(['auditor', 'admin'])->with(['/reports', '/reports?tab=pergerakan', '/reports?tab=kedaluwarsa', '/reports/export?tab=stok', '/transaction-history/export']);

it('petugas gudang tidak dapat membuka laporan maupun ekspor', function (string $uri) {
    $this->actingAs(as_role('petugas'))->get($uri)->assertForbidden();
})->with(['/reports', '/reports/export', '/products/export', '/transaction-history/export']);

it('verifikasi blockchain hanya untuk Auditor', function () {
    $this->actingAs(as_role('auditor'));
    $this->get('/verification')->assertOk();
    $this->get('/verification?q=TXN-2026-0001')->assertOk();

    $this->actingAs(as_role('admin'))->get('/verification')->assertForbidden();
    $this->actingAs(as_role('petugas'))->get('/verification')->assertForbidden();
});

it('halaman Transaksi Stok untuk Petugas dan Auditor, bukan Admin', function () {
    $this->actingAs(as_role('petugas'))->get('/stock-transactions')->assertOk();
    $this->actingAs(as_role('petugas'))->get('/stock-transactions?tipe=penyesuaian')->assertOk();
    $this->actingAs(as_role('auditor'))->get('/stock-transactions')->assertOk();
    $this->actingAs(as_role('admin'))->get('/stock-transactions')->assertForbidden();
});

it('manajemen pengguna hanya untuk Admin', function () {
    $this->actingAs(as_role('admin'))->get('/users')->assertOk();
    $this->actingAs(as_role('auditor'))->get('/users')->assertForbidden();
    $this->actingAs(as_role('petugas'))->get('/users')->assertForbidden();
});

it('login halaman tampil', fn () => $this->get('/login')->assertOk()->assertSee('SKINVENTORY'));
