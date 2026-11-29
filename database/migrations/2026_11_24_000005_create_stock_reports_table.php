<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Pengajuan/laporan stok dari Admin yang menunggu persetujuan Auditor. */
    public function up(): void
    {
        Schema::create('stock_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('stock_transaction_id')->nullable()->constrained('stock_transactions')->nullOnDelete();

            // masuk | keluar | penyesuaian_naik | penyesuaian_turun
            $table->string('type', 30);
            $table->unsignedInteger('quantity');
            $table->date('transaction_date')->nullable();
            $table->string('location')->nullable();
            $table->string('reference')->nullable();          // nomor surat jalan / PO
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->string('notes', 255)->nullable();         // untuk penyesuaian = alasan (wajib)
            $table->text('reviewer_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reports');
    }
};
