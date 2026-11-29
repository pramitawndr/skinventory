<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Product;
use App\Services\Chain\ChainClient;
use App\Services\Chain\ChainSteps;
use App\Services\StockLedger;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    private function rules(?Product $product = null): array
    {
        return [
            'sku' => ['required', 'string', 'max:50', Rule::unique('products', 'sku')->ignore($product?->id)],
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:100'],
            'category' => ['required', 'string', Rule::in(Product::CATEGORIES)],
            'size' => ['nullable', 'string', 'max:50'],
            'unit' => ['required', 'string', 'max:30'],
            'bpom_number' => ['nullable', 'string', 'max:50'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:100000000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    private function filtered(Request $request)
    {
        $query = Product::query()->withSum('batches', 'quantity');

        if ($request->filled('search')) {
            $s = $request->string('search');
            $query->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('sku', 'like', "%{$s}%")->orWhere('brand', 'like', "%{$s}%"));
        }
        if ($request->filled('category')) {
            $query->where('category', $request->string('category'));
        }
        if ($request->filled('active')) {
            $query->where('is_active', $request->string('active') === '1');
        }

        return $query->orderBy('name');
    }

    public function index(Request $request)
    {
        $categoryUnits = DB::table('batches')->join('products', 'products.id', '=', 'batches.product_id')
            ->selectRaw('products.category as category, SUM(batches.quantity) as units')
            ->groupBy('products.category')->orderByDesc('units')->get();
        $totalUnits = (int) $categoryUnits->sum('units');

        return view('products.index', [
            'products' => $this->filtered($request)->paginate(10)->withQueryString(),
            'totalProducts' => Product::count(),
            'totalUnits' => $totalUnits,
            'activeCategories' => Product::where('is_active', true)->distinct('category')->count('category'),
            'onchainCount' => Product::whereIn('onchain_status', ['confirmed', 'simulated'])->count(),
            'lowStockCount' => Product::withSum('batches', 'quantity')->get()->filter->isLowStock()->count(),
            'categories' => Product::CATEGORIES,
            'categoryShare' => $categoryUnits->map(fn ($r) => ['name' => $r->category, 'units' => (int) $r->units,
                'pct' => $totalUnits ? round($r->units / $totalUnits * 100, 1) : 0]),
        ]);
    }

    public function create()
    {
        $next = (Product::max('id') ?? 0) + 1;

        return view('products.form', ['product' => new Product(['sku' => sprintf('PRD-%03d', $next), 'unit' => 'Unit', 'min_stock' => 100, 'is_active' => true])]);
    }

    public function store(Request $request, StockLedger $ledger)
    {
        $product = Product::create($request->validate($this->rules()));

        if (ChainClient::isLive()) {
            return redirect()->route('products.index')
                ->with('success', 'Produk disimpan. Konfirmasi di MetaMask untuk mendaftarkannya ke blockchain.')
                ->with('autochain', ChainSteps::forProduct($product));
        }

        $ledger->registerProductSimulated($product);

        return redirect()->route('products.index')->with('success', 'Produk berhasil ditambahkan.');
    }

    public function edit(Product $product)
    {
        return view('products.form', compact('product'));
    }

    public function update(Request $request, Product $product)
    {
        $product->update($request->validate($this->rules($product)));

        return redirect()->route('products.index')->with('success', 'Produk berhasil diperbarui.');
    }

    public function destroy(Product $product)
    {
        if ($product->batches()->exists() || $product->isOnchain()) {
            return back()->with('error', 'Produk yang sudah memiliki batch atau tercatat di blockchain tidak dapat dihapus. Nonaktifkan saja.');
        }
        $product->delete();

        return redirect()->route('products.index')->with('success', 'Produk berhasil dihapus.');
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->get()->map(fn (Product $p) => [
            $p->sku, $p->name, $p->brand, $p->category, $p->size, $p->unit, $p->bpom_number,
            $p->total_stock, $p->min_stock, $p->is_active ? 'Aktif' : 'Nonaktif', $p->onchain_status, $p->onchain_tx_hash,
        ]);

        return Csv::download('data-produk-skinventory.csv',
            ['SKU', 'Nama', 'Merek', 'Kategori', 'Ukuran', 'Satuan', 'No. BPOM', 'Total Stok', 'Stok Minimum', 'Status', 'Status On-Chain', 'Tx Hash'], $rows);
    }
}
