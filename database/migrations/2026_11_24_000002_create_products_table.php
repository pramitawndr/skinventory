<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();                       // id ini = productId di smart contract
            $table->string('sku')->unique();
            $table->string('name');
            $table->string('brand')->nullable();
            $table->string('category');
            $table->string('size', 50)->nullable();          // contoh: 30ml
            $table->string('unit', 30)->default('Unit');
            $table->string('bpom_number', 50)->nullable();
            $table->unsignedInteger('min_stock')->default(100);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);

            // pending = belum didaftarkan ke kontrak, simulated = mode simulasi, confirmed = tercatat on-chain
            $table->string('onchain_status', 20)->default('pending');
            $table->string('onchain_tx_hash', 66)->nullable();
            $table->unsignedBigInteger('onchain_block')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
