<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Ledger transaksi stok. Cerminan event StockTransaction pada smart contract. */
    public function up(): void
    {
        Schema::create('stock_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            $table->string('transaction_code')->nullable()->unique();
            // awal | masuk | keluar | penyesuaian_naik | penyesuaian_turun
            $table->string('type', 30);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('balance_after');
            $table->string('notes', 255)->nullable();

            $table->string('actor_wallet', 42)->nullable();
            $table->unsignedBigInteger('chain_tx_id')->nullable()->unique(); // transactionId pada kontrak
            $table->string('blockchain_tx_hash', 66)->nullable()->index();
            $table->unsignedBigInteger('block_number')->nullable();
            $table->string('onchain_status', 20)->default('simulated');       // simulated | confirmed
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->index(['batch_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transactions');
    }
};
