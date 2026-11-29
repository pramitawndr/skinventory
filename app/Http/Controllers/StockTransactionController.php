<?php

namespace App\Http\Controllers;

use App\Models\StockTransaction;
use App\Services\Chain\ChainStatus;
use App\Support\Csv;
use Illuminate\Http\Request;

/** Halaman "Riwayat Transaksi" (ledger). */
class StockTransactionController extends Controller
{
    private function filtered(Request $request)
    {
        $q = StockTransaction::with('batch.product', 'user')->latest('occurred_at')->latest('id');

        if ($request->filled('search')) {
            $s = $request->string('search');
            $q->where(fn ($w) => $w->where('transaction_code', 'like', "%{$s}%")->orWhere('blockchain_tx_hash', 'like', "%{$s}%")
                ->orWhereHas('batch', fn ($b) => $b->where('batch_code', 'like', "%{$s}%")
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$s}%"))));
        }
        if ($request->filled('type') && array_key_exists($request->string('type')->toString(), StockTransaction::LABELS)) {
            $q->where('type', $request->string('type'));
        }
        if ($request->filled('from')) {
            $q->where('occurred_at', '>=', $request->date('from')->startOfDay());
        }
        if ($request->filled('to')) {
            $q->where('occurred_at', '<=', $request->date('to')->endOfDay());
        }
        if ($request->filled('status')) {
            $q->where('onchain_status', $request->string('status'));
        }

        return $q;
    }

    public function index(Request $request)
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return view('stock-transactions.index', [
            'transactions' => $this->filtered($request)->paginate(10)->withQueryString(),
            'total' => StockTransaction::count(),
            'confirmed' => StockTransaction::where('onchain_status', 'confirmed')->count(),
            'chain' => ChainStatus::snapshot(),
        ]);
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->limit(5000)->get()->map(fn (StockTransaction $t) => [
            $t->transaction_code, $t->label(), $t->batch->product->name, $t->batch->batch_code, $t->signedQuantity(), $t->balance_after,
            $t->occurred_at->format('Y-m-d H:i:s'), $t->user?->name, $t->actor_wallet, $t->onchain_status, $t->blockchain_tx_hash, $t->block_number, $t->notes,
        ]);

        return Csv::download('riwayat-transaksi-skinventory.csv',
            ['ID Transaksi', 'Jenis', 'Produk', 'Batch', 'Jumlah', 'Saldo Setelah', 'Waktu', 'Penanggung Jawab', 'Wallet Pencatat', 'Status', 'Tx Hash', 'Blok', 'Catatan'], $rows);
    }
}
