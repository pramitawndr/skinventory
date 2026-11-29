<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Product;
use App\Models\StockReport;
use App\Models\StockTransaction;
use App\Services\Chain\ChainStatus;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $critical = config('skinventory.critical_days');
        $soon = config('skinventory.soon_days');

        $categoryRows = DB::table('batches')
            ->join('products', 'products.id', '=', 'batches.product_id')
            ->selectRaw('products.category as category, SUM(batches.quantity) as units')
            ->groupBy('products.category')->orderByDesc('units')->get();
        $totalUnits = (int) $categoryRows->sum('units');

        $soonQuery = Batch::with('product')->where('quantity', '>', 0)->expiringWithin($soon);

        return view('dashboard', [
            'totalSku' => Product::where('is_active', true)->count(),
            'totalUnits' => $totalUnits,
            'registeredBatches' => Batch::whereIn('onchain_status', ['confirmed', 'simulated'])->count(),
            'confirmedBatches' => Batch::where('onchain_status', 'confirmed')->count(),
            'criticalBatches' => Batch::where('quantity', '>', 0)->whereDate('expiry_date', '<=', today()->addDays($critical))->count(),
            'pendingReports' => StockReport::where('status', 'pending')->whereIn('type', StockReport::ADJUSTMENTS)->count(),
            'categories' => $categoryRows->map(fn ($r) => [
                'name' => $r->category, 'units' => (int) $r->units,
                'pct' => $totalUnits ? round($r->units / $totalUnits * 100, 1) : 0,
            ]),
            'soonBatches' => (clone $soonQuery)->orderBy('expiry_date')->limit(3)->get(),
            'soonCount' => (clone $soonQuery)->count(),
            'recent' => StockTransaction::with('batch.product')->latest('occurred_at')->latest('id')->limit(5)->get(),
            'totalTransactions' => StockTransaction::count(),
            'chain' => ChainStatus::snapshot(),
        ]);
    }
}
