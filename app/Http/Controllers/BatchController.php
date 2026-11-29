<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Product;
use App\Services\Chain\ChainClient;
use App\Services\Chain\ChainSteps;
use App\Services\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BatchController extends Controller
{
    public function index(Request $request)
    {
        $query = Batch::with('product');

        if ($request->filled('search')) {
            $s = $request->string('search');
            $query->where(fn ($q) => $q->where('batch_code', 'like', "%{$s}%")
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$s}%")->orWhere('sku', 'like', "%{$s}%")));
        }
        if ($request->filled('product_id')) {
            $query->where('product_id', $request->integer('product_id'));
        }
        match ($request->string('status')->toString()) {
            'aman' => $query->safe(),
            'segera' => $query->expiringWithin(config('skinventory.soon_days')),
            'expired' => $query->expired(),
            'karantina' => $query->where('status', 'karantina'),
            default => null,
        };

        return view('batches.index', [
            'batches' => $query->orderBy('expiry_date')->paginate(10)->withQueryString(),
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'total' => Batch::count(),
            'safe' => Batch::safe()->count(),
            'soon' => Batch::expiringWithin(config('skinventory.soon_days'))->count(),
            'expired' => Batch::expired()->count(),
            'onchain' => Batch::where('onchain_status', 'confirmed')->count(),
        ]);
    }

    public function create()
    {
        return view('batches.form', [
            'batch' => new Batch(['status' => 'aktif']),
            'products' => Product::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, StockLedger $ledger)
    {
        $data = $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')->where('is_active', true)],
            'batch_code' => ['required', 'string', 'max:100', 'unique:batches,batch_code'],
            'manufacturing_date' => ['nullable', 'date', 'before_or_equal:today'],
            'expiry_date' => ['required', 'date', 'after:today', ...($request->filled('manufacturing_date') ? ['after:manufacturing_date'] : [])],
            'initial_stock' => ['required', 'integer', 'min:1', 'max:100000000'],
        ]);

        $batch = Batch::create($data + ['quantity' => 0, 'status' => 'aktif', 'onchain_status' => 'pending']);

        if (ChainClient::isLive()) {
            return redirect()->route('batches.index')
                ->with('success', 'Batch disimpan. Konfirmasi di MetaMask untuk mendaftarkannya beserta stok awal ke blockchain.')
                ->with('autochain', ChainSteps::forBatch($batch));
        }

        if ($batch->product->onchain_status === 'pending') {
            $ledger->registerProductSimulated($batch->product);
        }
        $ledger->registerBatchSimulated($batch, $request->user());

        return redirect()->route('batches.index')->with('success', 'Batch berhasil ditambahkan dan stok awal dicatat.');
    }

    public function edit(Batch $batch)
    {
        return view('batches.form', [
            'batch' => $batch,
            'products' => Product::where('is_active', true)->orWhere('id', $batch->product_id)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Batch $batch)
    {
        $locked = $batch->onchain_status !== 'pending'; // setelah tercatat, produk & stok awal terkunci

        $rules = [
            'batch_code' => ['required', 'string', 'max:100', Rule::unique('batches', 'batch_code')->ignore($batch->id)],
            'manufacturing_date' => ['nullable', 'date', 'before_or_equal:today'],
            'expiry_date' => ['required', 'date', ...($request->filled('manufacturing_date') ? ['after:manufacturing_date'] : [])],
            'status' => ['required', 'in:aktif,karantina,nonaktif'],
        ];
        if (! $locked) {
            $rules['product_id'] = ['required', 'exists:products,id'];
            $rules['initial_stock'] = ['required', 'integer', 'min:1', 'max:100000000'];
        }

        $batch->update($request->validate($rules));

        return redirect()->route('batches.index')->with('success', 'Data batch berhasil diperbarui.');
    }

    public function quarantine(Batch $batch)
    {
        $batch->update(['status' => $batch->status === 'karantina' ? 'aktif' : 'karantina']);

        return back()->with('success', $batch->status === 'karantina'
            ? "Batch {$batch->batch_code} ditandai karantina (tidak dapat menerima pengajuan stok baru)."
            : "Batch {$batch->batch_code} dikembalikan ke status aktif.");
    }

    public function destroy(Batch $batch)
    {
        if ($batch->transactions()->exists() || $batch->onchain_status === 'confirmed') {
            return back()->with('error', 'Batch yang sudah memiliki riwayat atau tercatat di blockchain tidak dapat dihapus.');
        }
        $batch->delete();

        return redirect()->route('batches.index')->with('success', 'Batch berhasil dihapus.');
    }
}
