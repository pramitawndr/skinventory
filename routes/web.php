<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\ChainController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StockReportController;
use App\Http\Controllers\StockTransactionController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\WalletAuthController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

// ---------------------------------------------------------------- tamu
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.process')->middleware('throttle:20,1');

    Route::post('/auth/wallet/nonce', [WalletAuthController::class, 'nonce'])->name('wallet.nonce')->middleware('throttle:20,1');
    Route::post('/auth/wallet/verify', [WalletAuthController::class, 'verify'])->name('wallet.verify')->middleware('throttle:20,1');
});

// ---------------------------------------------------------------- harus login
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // ===== Ketiga aktor (Admin, Petugas Gudang, Auditor/Manajer) =====
    // Dashboard, memantau stok & batch, pelacakan batch, dan riwayat transaksi.
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/batches', [BatchController::class, 'index'])->name('batches.index');
    Route::get('/transaction-history', [StockTransactionController::class, 'index'])->name('stock-transactions.index');
    Route::get('/tracking', [TrackingController::class, 'index'])->name('tracking.index');

    // Konfirmasi transaksi MetaMask: hak akses diperiksa per jenis di dalam controller.
    Route::post('/chain/confirm', [ChainController::class, 'confirm'])->name('chain.confirm');

    // ===== Admin & Auditor/Manajer: laporan (lihat & ekspor) =====
    Route::middleware('role:admin,auditor')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/products/export', [ProductController::class, 'export'])->name('products.export');
        Route::get('/transaction-history/export', [StockTransactionController::class, 'export'])->name('stock-transactions.export');
        Route::post('/chain/sync', [ChainController::class, 'sync'])->name('chain.sync');
    });

    // ===== Petugas Gudang: mencatat stok masuk/keluar & mengajukan penyesuaian =====
    Route::middleware('role:petugas')->group(function () {
        Route::post('/stock-transactions', [StockReportController::class, 'store'])->name('stock-reports.store');
    });

    // ===== Petugas Gudang (melihat status) & Auditor (antrean persetujuan) =====
    Route::middleware('role:petugas,auditor')->group(function () {
        Route::get('/stock-transactions', [StockReportController::class, 'index'])->name('stock-reports.index');
    });

    // ===== Auditor/Manajer: menyetujui/menolak penyesuaian & memverifikasi blockchain =====
    Route::middleware('role:auditor')->group(function () {
        Route::get('/verification', [VerificationController::class, 'index'])->name('verification.index');

        Route::post('/stock-reports/{stockReport}/approve', [StockReportController::class, 'approve'])->name('stock-reports.approve');
        Route::post('/stock-reports/{stockReport}/reject', [StockReportController::class, 'reject'])->name('stock-reports.reject');
    });

    // ===== Admin: mengelola produk, batch, pengguna, dan hak akses =====
    Route::middleware('role:admin')->group(function () {
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

        Route::get('/batches/create', [BatchController::class, 'create'])->name('batches.create');
        Route::post('/batches', [BatchController::class, 'store'])->name('batches.store');
        Route::get('/batches/{batch}/edit', [BatchController::class, 'edit'])->name('batches.edit');
        Route::put('/batches/{batch}', [BatchController::class, 'update'])->name('batches.update');
        Route::post('/batches/{batch}/quarantine', [BatchController::class, 'quarantine'])->name('batches.quarantine');
        Route::delete('/batches/{batch}', [BatchController::class, 'destroy'])->name('batches.destroy');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    });
});
