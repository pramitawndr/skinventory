<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ====================================================================
        //  DAFTAR PENGGUNA DEMO  -->  UBAH NAMA / EMAIL DI SINI
        //  Format: [Nama, Email, Role, Wallet, Aktif?]   (password semua: "password")
        //  Setelah mengubah, jalankan:  php artisan migrate:fresh --seed
        //
        //  Wallet = akun bawaan Hardhat. Semua aktor login & menandatangani dengan wallet.
        //   - Admin  = akun #0 = DEPLOYER kontrak => wallet pertama yang otomatis terdaftar di kontrak.
        //   - Petugas= akun #1, Auditor = akun #2 (didaftarkan Admin lewat Manajemen Pengguna -> Daftarkan).
        // ====================================================================
        $users = [
            ['Siti Rahmawati', 'admin@skinventory.id', User::ROLE_ADMIN, '0xf39Fd6e51aad88F6F4ce6aB8827279cffFb92266', true],
            ['Budi Santoso', 'petugas@skinventory.id', User::ROLE_PETUGAS, '0x70997970C51812dc3A010C7d01b50e0d17dc79C8', true],
            ['Hendra Wijaya, S.Farm', 'auditor@skinventory.id', User::ROLE_AUDITOR, '0x3C44CdDdB6a900fa2b585dd299e03d12FA4293BC', true],
            ['Rina Anggraini', 'rina.anggraini@skinventory.id', User::ROLE_PETUGAS, null, true],
            ['Dimas Pratama', 'dimas.pratama@skinventory.id', User::ROLE_PETUGAS, null, false],
        ];

        foreach ($users as [$name, $email, $role, $wallet, $active]) {
            User::updateOrCreate(['email' => $email], [
                'name' => $name, 'password' => 'password', 'role' => $role, 'wallet_address' => $wallet, 'is_active' => $active,
            ]);
        }

        // Data inventaris demo hanya untuk mode simulasi. Pada mode live, data dibuat lewat aplikasi + MetaMask.
        if (config('skinventory.mode') === 'simulation') {
            $this->call(DemoInventorySeeder::class);
        }
    }
}
