# SKINVENTORY

Sistem inventaris produk skincare berbasis blockchain: pencatatan stok, pelacakan batch, dan riwayat transaksi yang tidak dapat diubah.

**Stack:** Laravel 13 · Tailwind CSS v4 · Vite · ethers.js v6 · smart contract `SkincareInventory.sol` (Hardhat/Sepolia) · MetaMask

---

## 1. Menjalankan (pertama kali)

Syarat: **PHP 8.4+**, **Composer**, **Node.js 20+**.

```bash
composer install
npm install
cp .env.example .env          # Windows: copy .env.example .env
php artisan key:generate
touch database/database.sqlite   # Windows: type nul > database\database.sqlite
php artisan migrate:fresh --seed
npm run build                    # atau: npm run dev (saat mengedit tampilan)
php artisan serve
```

Buka http://localhost:8000. Akun demo (password semua: `password`):

| Role | Email | Wallet demo (Hardhat) |
|---|---|---|
| Admin | `admin@skinventory.id` | akun #0 (deployer kontrak) |
| Petugas Gudang | `petugas@skinventory.id` | akun #1 |
| Auditor / Manajer | `auditor@skinventory.id` | akun #2 |

> **Mengubah nama pengguna demo:** edit daftar `$users` di `database/seeders/DatabaseSeeder.php`, lalu `php artisan migrate:fresh --seed`.
> Atau tanpa mengulang database: login sebagai Admin → **Manajemen Pengguna** → ikon pensil → ubah **Nama Lengkap**.

> Jika sebelumnya sudah pernah `migrate` dari versi lama, **wajib** `php artisan migrate:fresh --seed` (skema berubah).

Default `BLOCKCHAIN_MODE=simulation`: seluruh fitur jalan tanpa MetaMask/kontrak, transaksi ditandai **Simulasi**.

---

## 2. Hak akses (sesuai use case)

| Fitur | Admin | Petugas Gudang | Auditor/Manajer |
|---|:-:|:-:|:-:|
| Login wallet & logout, dashboard | ✓ | ✓ | ✓ |
| Memantau stok & batch, pelacakan batch, riwayat transaksi | ✓ | ✓ | ✓ |
| Kelola produk & batch (termasuk registrasi on-chain) | ✓ | – | – |
| Kelola pengguna & hak akses | ✓ | – | – |
| Mencatat stok masuk / stok keluar | – | ✓ | – |
| Mengajukan penyesuaian stok | – | ✓ | – |
| Menyetujui / menolak pengajuan penyesuaian | – | – | ✓ |
| Memverifikasi transaksi blockchain | – | – | ✓ |
| Melihat & mengekspor laporan | ✓ | – | ✓ |

Alur stok:
- **Stok masuk/keluar:** Petugas Gudang mengisi form → (MetaMask pada mode live) → langsung tercatat di ledger/blockchain.
- **Penyesuaian:** Petugas mengajukan → Auditor memeriksa → **Setujui** (tanda tangan MetaMask) atau **Tolak** dengan alasan → saldo berubah hanya jika disetujui.
- **Produk & batch:** Admin menambah → MetaMask menandatangani `registerProduct` / `registerBatch`.

> **Catatan kontrak:** `SkincareInventory.sol` hanya mengenal satu peran penulis (`onlyAuditor`). Ketiga aktor harus didaftarkan lewat `addAuditor()`
> (tombol **Daftarkan** di Manajemen Pengguna) agar wallet-nya boleh menulis. Pembagian tugas antar-aktor dijaga **oleh aplikasi**, bukan oleh kontrak.

---

## 3. Mengintegrasikan dengan smart contract (mode live)

Dilakukan di laptop yang punya MetaMask + proyek Hardhat temanmu.

### A. Jalankan blockchain lokal & deploy kontrak
Di folder `blockchain/` milik temanmu:
```bash
npx hardhat node                                   # biarkan menyala
npx hardhat run scripts/deploy.js --network localhost
```
Catat alamat kontrak (biasanya `0x5FbDB2315678afecb367f032d93F642f64180aa3` pada deploy pertama).
**Akun deployer otomatis menjadi penulis pertama di kontrak, dan di seeder akun itu dipakai oleh Admin.**

### B. Atur MetaMask
1. Tambah jaringan: **RPC** `http://127.0.0.1:8545`, **Chain ID** `31337`, simbol `ETH` (aplikasi juga akan menawarkan menambahnya otomatis).
2. Import akun deployer memakai private key akun #0 Hardhat (yang tampil di terminal `hardhat node`).

### C. Atur `.env`
```
BLOCKCHAIN_MODE=live
BLOCKCHAIN_NETWORK_NAME="Hardhat Local"
BLOCKCHAIN_CHAIN_ID=31337
BLOCKCHAIN_RPC_URL=http://127.0.0.1:8545
BLOCKCHAIN_PUBLIC_RPC_URL=http://127.0.0.1:8545
BLOCKCHAIN_CONTRACT_ADDRESS=0x...alamat_dari_langkah_A
```
Lalu **mulai dari database bersih** (data demo simulasi tidak boleh dicampur dengan data on-chain):
```bash
php artisan config:clear
php artisan migrate:fresh --seed     # pada mode live, seeder hanya membuat akun, tanpa data inventaris
npm run build
```
Admin memakai wallet Hardhat #0 (`0xf39F…2266`), Petugas #1, Auditor #2. Untuk wallet lain: **Manajemen Pengguna → Ubah → isi alamat wallet**.

### D. Alur pakai
1. Login Admin lewat **Hubungkan MetaMask** (tanda tangan pesan, tanpa gas).
2. **Manajemen Pengguna** → klik **Daftarkan** untuk wallet Petugas dan Auditor (`addAuditor`, ditandatangani Admin).
3. **Data Produk → Tambah Produk** → MetaMask muncul → setujui (`registerProduct`).
4. **Data Batch → Tambah Batch** → setujui (`registerBatch`, sekaligus stok awal).
5. Login Petugas Gudang → **Transaksi Stok** → catat stok masuk/keluar (MetaMask), atau ajukan penyesuaian.
6. Login Auditor → **Transaksi Stok** → **Setujui & Catat** pengajuan penyesuaian (MetaMask).
7. Auditor membuka **Verifikasi Blockchain** untuk membandingkan database dengan receipt di node.

### E. Pindah ke Sepolia
Deploy kontrak ke Sepolia, lalu ganti di `.env`: `BLOCKCHAIN_NETWORK_NAME="Sepolia Testnet"`, `BLOCKCHAIN_CHAIN_ID=11155111`, kedua `*_RPC_URL` (Alchemy/Infura), `BLOCKCHAIN_EXPLORER_URL=https://sepolia.etherscan.io`, `BLOCKCHAIN_CONTRACT_ADDRESS`, `BLOCKCHAIN_START_BLOCK`. Badge "Sepolia Testnet" di UI otomatis mengikuti nilai ini, bukan hardcode.

---

## 4. Cara kerja keamanannya

- **Server tidak percaya browser.** Setelah MetaMask mengirim transaksi, browser hanya mengirim *tx hash*. Laravel membaca **receipt langsung dari node RPC**, memeriksa: status sukses, tujuan = alamat kontrak, wallet pengirim = wallet akun yang login, dan jenis/jumlah/batch pada event = data di database. Jika tidak cocok, ditolak.
- **Argumen transaksi dibuat server** dari database, bukan dari input browser.
- **Login MetaMask** memakai pesan bergaya EIP-4361, nonce sekali pakai (kedaluwarsa 5 menit); alamat penanda tangan dipulihkan di server.
- **Ledger append-only:** baris `stock_transactions` tidak dapat diubah/dihapus dari aplikasi, dan saldo batch selalu = penjumlahan ledger.
- Perubahan di luar aplikasi (mis. skrip Hardhat) ditarik lewat tombol **Sinkronkan** (Data Batch) atau `php artisan chain:sync`.

## 5. Pengujian

```bash
php artisan test        # 64 tes: hak akses, alur persetujuan, ledger, validasi, render halaman
```

## 6. Batasan yang perlu diketahui

- Hanya **satu smart contract** dan satu gudang (sesuai lingkup proyek).
- Tanggal kedaluwarsa, lokasi, no. surat jalan, dan data produk disimpan di database, bukan on-chain.
- Karantina batch hanya status di database (tidak ada fungsinya di kontrak).
- "Ekspor Excel" berupa CSV (dibuka di Excel); "PDF" lewat tombol Cetak browser.
- Font dimuat dari Google Fonts (perlu internet); tanpa internet tampil dengan font sistem.
