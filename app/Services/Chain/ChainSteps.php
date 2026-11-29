<?php

namespace App\Services\Chain;

use App\Models\Batch;
use App\Models\Product;
use App\Models\StockReport;
use App\Models\StockTransaction;

/**
 * Menyusun langkah transaksi MetaMask (nama fungsi kontrak + argumen) untuk dijalankan browser.
 * Argumen dibuat di SERVER dari data database, bukan dari input pengguna.
 */
class ChainSteps
{
    public static function forProduct(Product $p): array
    {
        return $p->isOnchain() ? [] : [['action' => 'registerProduct', 'args' => [$p->id], 'kind' => 'product', 'id' => $p->id,
            'label' => "Mendaftarkan produk {$p->sku}"]];
    }

    public static function forBatch(Batch $b): array
    {
        $b->loadMissing('product');
        $steps = self::forProduct($b->product);
        if (! $b->isOnchain()) {
            $steps[] = ['action' => 'registerBatch', 'args' => [$b->id, $b->product_id, $b->initial_stock], 'kind' => 'batch', 'id' => $b->id,
                'label' => "Mendaftarkan batch {$b->batch_code}"];
        }

        return $steps;
    }

    public static function forReport(StockReport $r): array
    {
        [$action, $args] = match ($r->type) {
            StockTransaction::TYPE_MASUK => ['recordStockIn', [$r->batch_id, $r->quantity]],
            StockTransaction::TYPE_KELUAR => ['recordStockOut', [$r->batch_id, $r->quantity]],
            StockTransaction::TYPE_ADJ_NAIK => ['adjustStock', [$r->batch_id, true, $r->quantity, (string) $r->notes]],
            StockTransaction::TYPE_ADJ_TURUN => ['adjustStock', [$r->batch_id, false, $r->quantity, (string) $r->notes]],
        };

        return [['action' => $action, 'args' => $args, 'kind' => 'report', 'id' => $r->id,
            'label' => 'Mencatat '.strtolower($r->typeLabel()).' '.$r->quantity.' unit']];
    }

    public static function forAuditor(string $wallet): array
    {
        return [['action' => 'addAuditor', 'args' => [$wallet], 'kind' => 'none', 'id' => 0, 'label' => 'Mendaftarkan wallet sebagai penandatangan di kontrak']];
    }
}
