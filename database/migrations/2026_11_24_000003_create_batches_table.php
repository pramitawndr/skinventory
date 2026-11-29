<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table) {
            $table->id();                       // id ini = batchId di smart contract
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('batch_code')->unique();
            $table->date('manufacturing_date')->nullable();
            $table->date('expiry_date');
            $table->unsignedInteger('initial_stock');
            // Saldo saat ini = saldo terakhir pada ledger (cache dari blockchain).
            $table->unsignedInteger('quantity')->default(0);
            $table->string('status', 20)->default('aktif');   // aktif | karantina | nonaktif

            $table->string('onchain_status', 20)->default('pending');
            $table->string('onchain_tx_hash', 66)->nullable();
            $table->unsignedBigInteger('onchain_block')->nullable();
            $table->timestamps();

            $table->index('expiry_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batches');
    }
};
