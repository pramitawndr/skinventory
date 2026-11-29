<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // admin | petugas | auditor
            $table->string('role', 20)->default('admin')->after('password');
            // Wallet MetaMask. Wajib untuk Auditor yang menulis ke blockchain, opsional untuk lainnya.
            $table->string('wallet_address', 42)->nullable()->unique()->after('role');
            $table->boolean('is_active')->default(true)->after('wallet_address');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['wallet_address']);
            $table->dropColumn(['role', 'wallet_address', 'is_active']);
        });
    }
};
