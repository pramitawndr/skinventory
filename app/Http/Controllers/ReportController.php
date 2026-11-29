<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Product;
use App\Models\StockTransaction;
use App\Services\Chain\ChainStatus;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Halaman "Laporan Inventaris": Laporan Stok, Pergerakan Stok, dan Kedaluwarsa Batch. */
class ReportController extends Controller
{
    private const IN = "('awal','masuk','penyesuaian_naik')";
    private const OUT = "('keluar','penyesuaian_turun')";

    private function range(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'tab' => ['nullable', 'in:stok,pergerakan,kedaluwarsa']]);

        $from = $request->filled('from') ? $request->date('from')->startOfDay() : now()->startOfMonth();
        $to = $request->filled('to') ? $request->date('to')->endOfDay() : now()->endOfDay();

        return [$from, $to];
    }

    /** Ringkasan per produk: stok awal periode, masuk, keluar, saldo akhir. */
    private function stockRows(Carbon $from, Carbon $to, ?string $category)
    {
        $agg = DB::table('stock_transactions as t')
            ->join('batches as b', 'b.id', '=', 't.batch_id')
            ->selectRaw('b.product_id as product_id,
                SUM(CASE WHEN t.occurred_at < ? THEN (CASE WHEN t.type IN '.self::IN.' THEN t.quantity ELSE -t.quantity END) ELSE 0 END) as opening,
                SUM(CASE WHEN t.occurred_at >= ? AND t.occurred_at <= ? AND t.type IN '.self::IN.' THEN t.quantity ELSE 0 END) as inbound,
                SUM(CASE WHEN t.occurred_at >= ? AND t.occurred_at <= ? AND t.type IN '.self::OUT.' THEN t.quantity ELSE 0 END) as outbound',
                [$from, $from, $to, $from, $to])
            ->where('t.occurred_at', '<=', $to)
            ->groupBy('b.product_id')->get()->keyBy('product_id');

        $products = Product::with(['batches' => fn ($q) => $q->where('quantity', '>', 0)->orderBy('expiry_date')])
            ->when($category, fn ($q) => $q->where('category', $category))->orderBy('name')->get();

        return $products->map(function (Product $p) use ($agg) {
            $a = $agg->get($p->id);
            $opening = (int) ($a->opening ?? 0);
            $in = (int) ($a->inbound ?? 0);
            $out = (int) ($a->outbound ?? 0);

            return (object) [
                'product' => $p, 'opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => $opening + $in - $out,
                'nearest' => $p->batches->first(),
            ];
        })->filter(fn ($r) => $r->opening || $r->in || $r->out || $r->closing)->values();
    }

    public function index(Request $request)
    {
        [$from, $to] = $this->range($request);
        $tab = $request->query('tab', 'stok');
        $category = $request->filled('category') ? $request->string('category')->toString() : null;

        $rows = $this->stockRows($from, $to, $category);

        $bands = [
            'aman' => Batch::where('quantity', '>', 0)->whereDate('expiry_date', '>', today()->addDays(365))->count(),
            'perhatian' => Batch::where('quantity', '>', 0)->whereDate('expiry_date', '>', today()->addDays(config('skinventory.soon_days')))->whereDate('expiry_date', '<=', today()->addDays(365))->count(),
            'segera' => Batch::where('quantity', '>', 0)->expiringWithin(config('skinventory.soon_days'))->count(),
            'expired' => Batch::where('quantity', '>', 0)->expired()->count(),
        ];

        $byCategory = $rows->groupBy(fn ($r) => $r->product->category)->map(fn ($g) => [
            'in' => $g->sum('in'), 'out' => $g->sum('out'), 'closing' => $g->sum('closing'),
        ])->sortByDesc('closing');

        return view('reports.index', [
            'tab' => $tab, 'from' => $from, 'to' => $to, 'category' => $category, 'categories' => Product::CATEGORIES,
            'rows' => $rows, 'bands' => $bands, 'byCategory' => $byCategory,
            'totals' => ['closing' => $rows->sum('closing'), 'in' => $rows->sum('in'), 'out' => $rows->sum('out'), 'skus' => $rows->count()],
            'movements' => $tab === 'pergerakan' ? $this->movements($from, $to, $category)->paginate(15)->withQueryString() : null,
            'expiring' => $tab === 'kedaluwarsa' ? Batch::with('product')->where('quantity', '>', 0)->orderBy('expiry_date')->paginate(15)->withQueryString() : null,
            'chain' => ChainStatus::snapshot(),
            'signer' => $request->user(),
        ]);
    }

    private function movements(Carbon $from, Carbon $to, ?string $category)
    {
        return StockTransaction::with('batch.product', 'user')
            ->whereBetween('occurred_at', [$from, $to])
            ->when($category, fn ($q) => $q->whereHas('batch.product', fn ($p) => $p->where('category', $category)))
            ->latest('occurred_at')->latest('id');
    }

    public function export(Request $request)
    {
        [$from, $to] = $this->range($request);
        $tab = $request->query('tab', 'stok');
        $category = $request->filled('category') ? $request->string('category')->toString() : null;

        if ($tab === 'pergerakan') {
            $rows = $this->movements($from, $to, $category)->limit(5000)->get()->map(fn ($t) => [
                $t->transaction_code, $t->label(), $t->batch->product->name, $t->batch->batch_code, $t->signedQuantity(),
                $t->balance_after, $t->occurred_at->format('Y-m-d H:i'), $t->onchain_status, $t->blockchain_tx_hash,
            ]);

            return Csv::download('laporan-pergerakan-stok.csv', ['ID', 'Jenis', 'Produk', 'Batch', 'Jumlah', 'Saldo', 'Waktu', 'Status', 'Tx Hash'], $rows);
        }

        if ($tab === 'kedaluwarsa') {
            $rows = Batch::with('product')->where('quantity', '>', 0)->orderBy('expiry_date')->get()->map(fn (Batch $b) => [
                $b->batch_code, $b->product->name, $b->quantity, $b->expiry_date->format('Y-m-d'), $b->daysLeft(), $b->expiryState(),
            ]);

            return Csv::download('laporan-kedaluwarsa-batch.csv', ['Batch', 'Produk', 'Stok', 'Kedaluwarsa', 'Sisa Hari', 'Status'], $rows);
        }

        $rows = $this->stockRows($from, $to, $category)->map(fn ($r) => [
            $r->product->sku, $r->product->name, $r->product->category, $r->opening, $r->in, $r->out, $r->closing,
        ]);

        return Csv::download('laporan-stok-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv',
            ['SKU', 'Produk', 'Kategori', 'Stok Awal', 'Total Masuk', 'Total Keluar', 'Saldo Akhir'], $rows);
    }
}
