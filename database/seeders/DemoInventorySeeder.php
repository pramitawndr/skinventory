<?php

namespace Database\Seeders;

use App\Models\Batch;
use App\Models\Product;
use App\Models\StockReport;
use App\Models\StockTransaction as T;
use App\Models\User;
use App\Services\StockLedger;
use Illuminate\Database\Seeder;

/** Data contoh (mengikuti desain Figma). Tanggal dibuat relatif terhadap hari ini. */
class DemoInventorySeeder extends Seeder
{
    public function run(StockLedger $ledger): void
    {
        $auditor = User::where('role', User::ROLE_AUDITOR)->firstOrFail();
        $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
        $petugas = User::where('role', User::ROLE_PETUGAS)->firstOrFail();

        $products = [
            ['PRD-SRM-001', 'Niacinamide 10% Barrier Serum 30ml', 'Serum', '30ml', 'NA18220108849', 500],
            ['PRD-TNR-002', 'Centella Calming Toner 150ml', 'Toner', '150ml', 'NA18210103445', 500],
            ['PRD-CLN-003', 'Hydrating Low pH Gentle Cleanser 100ml', 'Pembersih', '100ml', 'NA18211204899', 500],
            ['PRD-MST-004', 'Ceramide Barrier Moisturizer Gel 50g', 'Pelembab', '50g', 'NA18210101123', 1000],
            ['PRD-SUN-005', 'UV Shield SPF 50+ PA++++ 50ml', 'Tabir Surya', '50ml', 'NA18221700431', 1000],
            ['PRD-EYE-006', 'Peptide Eye Recovery Cream 15ml', 'Krim Mata', '15ml', 'NA18230100777', 300],
        ];
        foreach ($products as [$sku, $name, $cat, $size, $bpom, $min]) {
            $p = Product::create(['sku' => $sku, 'name' => $name, 'brand' => 'Derma Lab', 'category' => $cat, 'size' => $size,
                'unit' => 'Unit', 'bpom_number' => $bpom, 'min_stock' => $min, 'is_active' => true]);
            $ledger->registerProductSimulated($p);
        }

        // [kode, id produk, produksi (hari lalu), kedaluwarsa (hari dari sekarang), stok awal, [aktivitas: jenis, jumlah, hari lalu, catatan, pelapor]]
        $batches = [
            ['BTH-SRM-2401', 1, 120, 330, 1500, [[T::TYPE_KELUAR, 220, 30, 'Fulfillment Klinik Surabaya', $petugas], [T::TYPE_KELUAR, 80, 2, 'Pengiriman Distributor', $petugas]]],
            ['BTH-TNR-2403', 2, 100, 280, 600, [[T::TYPE_MASUK, 250, 3, 'Penerimaan batch produksi pabrik Cikarang PO#88921', $petugas]]],
            ['BTH-CLN-2408', 3, 200, 68, 2400, []],
            ['BTH-MST-2311', 4, 400, -40, 120, []],
            ['BTH-SUN-2405', 5, 90, 520, 3650, [[T::TYPE_KELUAR, 500, 5, 'Distribusi retail Q4', $petugas]]],
            ['BTH-GLW-2302', 1, 300, 42, 120, []],
            ['BTH-SUN-2309', 5, 280, 57, 142, [[T::TYPE_ADJ_TURUN, 8, 10, 'Selisih stok opname: kemasan rusak', $petugas]]],
            ['BTH-EYE-2406', 6, 60, 400, 600, [[T::TYPE_KELUAR, 45, 4, 'Pengiriman klinik mitra', $petugas]]],
        ];

        foreach ($batches as [$code, $pid, $made, $exp, $initial, $activities]) {
            $b = Batch::create([
                'product_id' => $pid, 'batch_code' => $code, 'manufacturing_date' => today()->subDays($made),
                'expiry_date' => today()->addDays($exp), 'initial_stock' => $initial, 'quantity' => 0, 'status' => 'aktif',
            ]);
            $ledger->registerBatchSimulated($b, $admin, now()->subDays($made > 150 ? 150 : $made)->setTime(8, 30));

            foreach ($activities as [$type, $qty, $daysAgo, $note, $by]) {
                // Stok masuk/keluar dicatat sendiri oleh Petugas; penyesuaian disetujui & ditandatangani Auditor.
                $signer = in_array($type, [T::TYPE_ADJ_NAIK, T::TYPE_ADJ_TURUN], true) ? $auditor : $by;
                $ledger->recordSimulated($b->fresh(), $type, $qty, $by, $note, now()->subDays($daysAgo)->setTime(rand(9, 16), rand(0, 59)), $signer);
            }
        }

        // Dua pengajuan penyesuaian dari Petugas Gudang yang menunggu persetujuan Auditor.
        StockReport::create(['batch_id' => 3, 'user_id' => $petugas->id, 'type' => T::TYPE_ADJ_NAIK, 'quantity' => 5, 'status' => 'pending',
            'transaction_date' => today(), 'location' => 'Gudang Pusat Cikarang', 'notes' => 'Selisih stok opname: 5 unit ditemukan di rak lain']);
        StockReport::create(['batch_id' => 2, 'user_id' => $petugas->id, 'type' => T::TYPE_ADJ_TURUN, 'quantity' => 12, 'status' => 'pending',
            'transaction_date' => today(), 'location' => 'Gudang Pusat Cikarang', 'notes' => 'Selisih stok opname: botol pecah saat bongkar muat']);
    }
}
